<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\StudentProvisioner;
use App\Services\EnquiryJourney;
use App\Services\{FeePlans,ModuleAccess,DynamicForms};
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class AdmissionsController extends ResourceController
{
    protected $format = 'json';

    private const DOCUMENT_LIMIT = 5;
    private const DOCUMENT_BYTES = 2 * 1024 * 1024;

    public function index()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $query = db_connect()->table('admission_applications')
            ->select('id, application_number, applicant_name, requested_grade, academic_year_id, status, submitted_at')
            ->where('tenant_id', $identity['tenant_id']);
        $status = $this->request->getGet('status');
        if ($status !== null) {
            if (!in_array($status, ['submitted', 'admitted', 'rejected'], true)) {
                return $this->failValidationErrors(['status' => 'Invalid application status.']);
            }
            $query->where('status', $status);
        }
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $search=$this->request->getGet('search');
        if($search!==null){if(!is_string($search)||mb_strlen($search)>100)return $this->failValidationErrors(['search'=>'Use at most 100 characters.']);if(trim($search)!=='')$query->groupStart()->like('application_number',trim($search))->orLike('applicant_name',trim($search))->groupEnd();}
        $total = $query->countAllResults(false);
        return $this->respond([
            'data' => $query->orderBy('id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray(),
            'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total],
        ]);
    }

    public function show($id = null)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $application = $db->table('admission_applications')
            ->select('id, application_number, applicant_name, applicant_email, date_of_birth, requested_grade, academic_year_id, status, submitted_at, reviewed_by_user_id, reviewed_at, created_at, enrollment_id, required_document_types')
            ->where(['id' => $id, 'tenant_id' => $tenant])->get()->getRowArray();
        if (!$application) return $this->failNotFound('Application not found.');
        $key = ['application_id' => $id, 'tenant_id' => $tenant];
        $application['tenant_id']=$tenant;
        $checklist=EnquiryJourney::documentChecklist($application);unset($application['tenant_id']);
        $application['required_document_types']=json_decode($application['required_document_types']??'[]',true)??[];
        $account=$db->table('users u')->select('u.status,p.id AS student_id')->join('student_profiles p','p.user_id=u.id AND p.tenant_id=u.tenant_id','left')->where(['u.tenant_id'=>$tenant,'u.email'=>$application['applicant_email']])->get()->getRowArray();
        $link=$db->table('admission_applications')->select('fee_plan_assignment_id')->where($key=['id'=>$id,'tenant_id'=>$tenant])->get()->getRowArray();
        $key=['application_id'=>$id,'tenant_id'=>$tenant];
        return $this->respond([
            'completion'=>['needs_learner_account'=>!$account,'account_conflict'=>(bool)($account&&(!$account['student_id']||$account['status']!=='active')),'student_id'=>$account['student_id']??null,'finance_enabled'=>ModuleAccess::enabled((int)$tenant,'finance'),'fee_plan_assignment_id'=>$link['fee_plan_assignment_id']],
            'checklist'=>$checklist,
            'data' => $application,
            'guardians' => $db->table('admission_guardians')->select('guardian_name, relationship, email, phone')->where($key)->get()->getResultArray(),
            'history' => $db->table('admission_status_history')->select('from_status, to_status, note, created_at')
                ->where($key)->orderBy('id')->get()->getResultArray(),
            'document_reviews'=>$db->table('admission_document_reviews')->select('document_id,status,note,original_name,created_at')->where($key)->orderBy('id')->get()->getResultArray(),
            'documents' => $db->table('admission_documents')->select('id, document_type, original_name, size_bytes, created_at, review_status, review_note, revision, reviewed_at')
                ->where($key)->orderBy('id')->get()->getResultArray(),
        ]);
    }

    public function enrollmentOptions($id)
    {
        $this->response->setHeader('Cache-Control','no-store');
        $identity=$this->manager();if(!$identity)return $this->failForbidden();
        $db=db_connect();$tenant=$identity['tenant_id'];
        $application=$db->table('admission_applications')->select('academic_year_id,requested_grade,status')->where(['id'=>$id,'tenant_id'=>$tenant])->get()->getRowArray();
        if(!$application)return $this->failNotFound('Application not found.');
        $page=filter_var($this->request->getGet('page')??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($page===false)return $this->failValidationErrors(['page'=>'Use a valid section page.']);
        $query=$db->table('sections s')->join('classes c','c.id=s.class_id AND c.tenant_id=s.tenant_id')->join('academic_years y','y.id=c.academic_year_id AND y.tenant_id=c.tenant_id')->where(['s.tenant_id'=>$tenant,'c.academic_year_id'=>$application['academic_year_id']])->where('LOWER(c.grade_level)',mb_strtolower($application['requested_grade']))->where('y.status !=','closed');
        $total=$query->countAllResults(false);
        $rows=$query->select('s.id,s.name,s.capacity,c.name AS program')->orderBy('c.name')->orderBy('s.name')->orderBy('s.id')->get(25,($page-1)*25)->getResultArray();
        $supplements=$db->table('dynamic_forms f')->join('dynamic_form_assignments a','a.form_id=f.id')->where(['a.tenant_id'=>$tenant,'a.enabled'=>1,'f.context'=>'learner','f.archived'=>0])->where('f.published_version_id IS NOT NULL')->countAllResults();
        return $this->respond(['data'=>$rows,'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total],'has_learner_supplements'=>$supplements>0]);
    }

    public function create()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        return $this->submitApplication($identity, false);
    }

    public function convertEnquiry($id)
    {
        $identity=$this->manager();if(!$identity)return $this->failForbidden();
        return $this->submitApplication($identity,false,(int)$id);
    }

    public function trackingCode($id)
    {
        $this->response->setHeader('Cache-Control','no-store');
        $identity=$this->manager();if(!$identity)return $this->failForbidden();
        $db=db_connect();return $this->transaction($db,function()use($db,$identity,$id){
            $application=$db->query('SELECT id FROM admission_applications WHERE id=? AND tenant_id=? FOR UPDATE',[$id,$identity['tenant_id']])->getRowArray();
            if(!$application)throw new DomainException('Application not found.',404);
            $code=bin2hex(random_bytes(24));
            $db->table('admission_applications')->where('id',$id)->update(['tracking_hash'=>hash('sha256',$code)]);
            $this->insert($db,'audit_logs',['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'entity_type'=>'admission_application','entity_id'=>$id,'action'=>'admission.tracking_rotated','created_at'=>gmdate('Y-m-d H:i:s')]);
            return $this->respond(['tracking_code'=>$code]);
        });
    }

    public function reviewDocument($applicationId,$documentId)
    {
        $identity=$this->manager();if(!$identity)return $this->failForbidden();
        $data=$this->request->getJSON(true);
        if(!is_array($data)||array_diff(array_keys($data),['revision','status','note'])||!is_int($data['revision']??null)||!in_array($data['status']??null,['accepted','rejected'],true)||!is_string($data['note']??'')||mb_strlen($data['note']??'')>2000||($data['status']==='rejected'&&trim($data['note']??'')===''))return $this->failValidationErrors(['review'=>'Choose accept/reject, the current revision and a reason for any rejection (up to 2000 characters).']);
        $db=db_connect();return $this->transaction($db,function()use($db,$identity,$applicationId,$documentId,$data){
            $application=$db->query('SELECT status FROM admission_applications WHERE id=? AND tenant_id=? FOR UPDATE',[$applicationId,$identity['tenant_id']])->getRowArray();
            if(!$application)throw new DomainException('Application not found.',404);
            if($application['status']!=='submitted')throw new DomainException('Decided applications are read only.',409);
            $row=$db->table('admission_documents')->select('id,revision,original_name,checksum_sha256')->where(['id'=>$documentId,'application_id'=>$applicationId,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();
            if(!$row)throw new DomainException('Document not found.',404);
            if((int)$row['revision']!==$data['revision'])throw new DomainException('The document changed. Reload before reviewing.',409);
            $now=gmdate('Y-m-d H:i:s');$revision=$data['revision']+1;
            $db->table('admission_documents')->where('id',$documentId)->update(['review_status'=>$data['status'],'review_note'=>trim($data['note']??''),'revision'=>$revision,'reviewed_by'=>$identity['user_id'],'reviewed_at'=>$now]);
            $this->insert($db,'admission_document_reviews',['tenant_id'=>$identity['tenant_id'],'application_id'=>$applicationId,'document_id'=>$documentId,'actor_user_id'=>$identity['user_id'],'status'=>$data['status'],'note'=>trim($data['note']??''),'original_name'=>$row['original_name'],'checksum_sha256'=>$row['checksum_sha256'],'created_at'=>$now]);
            $this->insert($db,'audit_logs',['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'entity_type'=>'admission_document','entity_id'=>$documentId,'action'=>'admission.document_'.$data['status'],'created_at'=>$now]);
            return $this->respond(['id'=>(int)$documentId,'revision'=>$revision,'status'=>$data['status']]);
        });
    }

    public function documentRequirements($id)
    {
        $identity=$this->manager();if(!$identity)return $this->failForbidden();
        $data=$this->request->getJSON(true);
        if(!is_array($data)||array_diff(array_keys($data),['expected','required']))return $this->failValidationErrors(['body'=>'Supply expected and required document type lists.']);
        try{$expected=EnquiryJourney::documentTypes($data['expected']??null);$required=EnquiryJourney::documentTypes($data['required']??null);}catch(DomainException $error){return $this->fail($error->getMessage(),400);}
        $db=db_connect();return $this->transaction($db,function()use($db,$identity,$id,$expected,$required){
            $application=$db->query('SELECT status,required_document_types FROM admission_applications WHERE id=? AND tenant_id=? FOR UPDATE',[$id,$identity['tenant_id']])->getRowArray();
            if(!$application)throw new DomainException('Application not found.',404);
            if($application['status']!=='submitted')throw new DomainException('Decided applications are read only.',409);
            if((json_decode($application['required_document_types']??'[]',true)??[])!==$expected)throw new DomainException('The document requirements changed. Reload before saving.',409);
            $db->table('admission_applications')->where('id',$id)->update(['required_document_types'=>json_encode($required,JSON_THROW_ON_ERROR)]);
            $this->recordStatus($db,$identity,(int)$id,'submitted','submitted','Required document checklist updated: '.implode(', ',$required));
            return $this->respond(['required_document_types'=>$required]);
        });
    }

    public function intakes()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        return $this->respond(['data' => $this->intakeYears($identity['tenant_id'], false)]);
    }

    public function setIntake($yearId)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !is_bool($data['is_open'] ?? null)) {
            return $this->failValidationErrors(['is_open' => 'Choose open or closed.']);
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $year = $db->table('academic_years')->where(['id' => $yearId, 'tenant_id' => $tenant])->get()->getRowArray();
        if (!$year) return $this->failNotFound('Academic year not found.');
        if ($year['status'] === 'closed' && $data['is_open']) {
            return $this->failValidationErrors(['is_open' => 'A closed academic year cannot accept applications.']);
        }
        return $this->transaction($db, function () use ($db, $identity, $tenant, $yearId, $data) {
            if (!$db->table('admission_intakes')->upsert(['tenant_id' => $tenant, 'academic_year_id' => $yearId, 'is_open' => $data['is_open']])) {
                throw new RuntimeException('The intake setting could not be saved.');
            }
            $this->insert($db, 'audit_logs', [
                'tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'], 'entity_type' => 'academic_year',
                'entity_id' => $yearId, 'action' => $data['is_open'] ? 'admission.intake_opened' : 'admission.intake_closed',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return $this->respond(['is_open' => $data['is_open']]);
        });
    }

    public function publicIntakes()
    {
        $slug = $this->request->getGet('tenant');
        $tenant = $this->publicTenant($slug);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!$tenant) return $this->failNotFound('Workspace not found.');
        return $this->respond([
            'institution' => $tenant['name'],
            'data' => $this->intakeYears((int) $tenant['id'], true),
        ]);
    }

    public function apply()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!$this->allowPublicRequest('apply', 10)) return $this->fail('Too many requests. Try again in a few minutes.', 429);
        $data = $this->request->getJSON(true);
        $tenant = $this->publicTenant(is_array($data) ? ($data['tenant'] ?? null) : null);
        if (!$tenant) return $this->failNotFound('Workspace not found.');
        return $this->submitApplication(['tenant_id' => (int) $tenant['id'], 'user_id' => null], true);
    }

    public function publicStatus()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!$this->allowPublicRequest('status', 30)) return $this->fail('Too many requests. Try again in a few minutes.', 429);
        $data = $this->request->getJSON(true);
        $code = is_array($data) ? ($data['tracking_code'] ?? null) : null;
        $tenant = $this->publicTenant(is_array($data) ? ($data['tenant'] ?? null) : null);
        if (!$tenant || !is_string($code) || !preg_match('/\A[a-f0-9]{48}\z/i', $code)) {
            return $this->failNotFound('Application not found. Check the workspace and tracking code.');
        }
        $application = db_connect()->table('admission_applications')->select('id,tenant_id,required_document_types,application_number,status,submitted_at,reviewed_at')
            ->where(['tenant_id' => $tenant['id'], 'tracking_hash' => hash('sha256', strtolower($code))])->get()->getRowArray();
        if(!$application)return $this->failNotFound('Application not found. Check the workspace and tracking code.');
        if(isset($data['include_documents'])&&!is_bool($data['include_documents']))return $this->failValidationErrors(['include_documents'=>'Choose true or false.']);
        if(($data['include_documents']??false)===true){
            $application['checklist']=EnquiryJourney::documentChecklist($application);
            $application['documents']=db_connect()->table('admission_documents')->select('id,document_type,original_name,review_status,review_note,revision')->where(['tenant_id'=>$tenant['id'],'application_id'=>$application['id']])->orderBy('id')->get()->getResultArray();
        }
        unset($application['id'],$application['tenant_id'],$application['required_document_types']);
        return $this->respond($application);
    }

    public function uploadDocument()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!$this->allowPublicRequest('document', 30)) return $this->fail('Too many requests. Try again in a few minutes.', 429);
        $tenant = $this->publicTenant($this->request->getPost('tenant'));
        $code = $this->request->getPost('tracking_code');
        if (!$tenant || !is_string($code) || !preg_match('/\A[a-f0-9]{48}\z/i', $code)) {
            return $this->failNotFound('Application not found. Check the workspace and tracking code.');
        }

        $type = $this->request->getPost('document_type');
        if (!in_array($type, ['identity', 'academic_record', 'other'], true)) {
            return $this->failValidationErrors(['document_type' => 'Choose a document type.']);
        }
        $file = $this->request->getFile('document');
        if (!$file || !$file->isValid() || $file->getSize() < 1 || $file->getSize() > self::DOCUMENT_BYTES
            || strtolower(pathinfo($file->getClientName(), PATHINFO_EXTENSION)) !== 'pdf'
            || $file->getMimeType() !== 'application/pdf') {
            return $this->failValidationErrors(['document' => 'Choose a PDF file of 2 MB or less.']);
        }
        $contents = file_get_contents($file->getTempName(), false, null, 0, self::DOCUMENT_BYTES + 1);
        if ($contents === false || strlen($contents) > self::DOCUMENT_BYTES || !str_starts_with($contents, '%PDF-')) {
            return $this->failValidationErrors(['document' => 'Choose a valid PDF file.']);
        }
        $clientName = basename(str_replace('\\', '/', $file->getClientName()));
        $name = substr(preg_replace('/[^a-zA-Z0-9._ -]/', '_', pathinfo($clientName, PATHINFO_FILENAME)), 0, 150) . '.pdf';
        $replace=$this->request->getPost('replace_document_id');$replaceRevision=$this->request->getPost('replace_revision');
        if($replace!==null&&$replace!==''&&(!is_string($replace)||!ctype_digit($replace)||!is_string($replaceRevision)||!ctype_digit($replaceRevision)))return $this->failValidationErrors(['replace_document_id'=>'Choose a rejected document and its current revision.']);
        $replace=$replace?(int)$replace:null;
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $tenant, $code, $type, $contents, $name,$replace,$replaceRevision) {
            $application = $db->query('SELECT id, status FROM admission_applications WHERE tenant_id=? AND tracking_hash=? FOR UPDATE',
                [$tenant['id'], hash('sha256', strtolower($code))])->getRowArray();
            if (!$application) throw new DomainException('Application not found. Check the workspace and tracking code.', 404);
            if ($application['status'] !== 'submitted') throw new DomainException('This application no longer accepts documents.', 409);
            $key = ['tenant_id' => $tenant['id'], 'application_id' => $application['id']];
            $checksum = hash('sha256', $contents);
            $documents = $db->table('admission_documents');
            $replaced=$replace?$db->table('admission_documents')->select('id,document_type,review_status,revision')->where($key+['id'=>$replace])->get()->getRowArray():null;
            if($replace&&(!$replaced||$replaced['review_status']!=='rejected'||$replaced['document_type']!==$type||(int)$replaced['revision']!==(int)$replaceRevision))throw new DomainException('Choose a current rejected document of the same type to replace.',409);
            if ($documents->where($key + ['checksum_sha256' => $checksum])->where('id !=',$replace??0)->countAllResults()) {
                throw new DomainException('This document has already been uploaded.', 409);
            }
            if (!$replace && $documents->where($key)->countAllResults() >= self::DOCUMENT_LIMIT) {
                throw new DomainException('This application already has five documents.', 409);
            }
            $now = date('Y-m-d H:i:s');
            if($replace){
                if(!$db->query('UPDATE admission_documents SET original_name=?,size_bytes=?,checksum_sha256=?,contents=UNHEX(?),review_status=?,review_note=NULL,reviewed_by=NULL,reviewed_at=NULL,revision=revision+1,created_at=? WHERE id=? AND tenant_id=? AND application_id=?',[$name,strlen($contents),$checksum,bin2hex($contents),'pending',$now,$replace,$tenant['id'],$application['id']]))throw new RuntimeException('The replacement document could not be saved.');
                $this->insert($db,'admission_document_reviews',['tenant_id'=>$tenant['id'],'application_id'=>$application['id'],'document_id'=>$replace,'status'=>'pending','note'=>'Applicant replaced a rejected document.','original_name'=>$name,'checksum_sha256'=>$checksum,'created_at'=>$now]);
                $this->insert($db,'audit_logs',['tenant_id'=>$tenant['id'],'entity_type'=>'admission_document','entity_id'=>$replace,'action'=>'admission.document_replaced','created_at'=>$now]);
                return $this->respondCreated(['original_name'=>$name,'document_type'=>$type]);
            }
            if (!$db->query(
                'INSERT INTO admission_documents (tenant_id, application_id, document_type, original_name, size_bytes, checksum_sha256, contents, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, UNHEX(?), ?)',
                [$tenant['id'], $application['id'], $type, $name, strlen($contents), $checksum, bin2hex($contents), $now]
            )) {
                throw new RuntimeException('The document could not be stored.');
            }
            $id = (int) $db->insertID();
            $this->insert($db, 'audit_logs', [
                'tenant_id' => $tenant['id'], 'entity_type' => 'admission_document', 'entity_id' => $id,
                'action' => 'admission.document_uploaded', 'created_at' => $now,
            ]);
            return $this->respondCreated(['original_name' => $name, 'document_type' => $type]);
        });
    }

    public function downloadDocument($applicationId, $documentId)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $document = $db->table('admission_documents')->select('id, original_name, contents')->where([
            'tenant_id' => $identity['tenant_id'], 'application_id' => $applicationId, 'id' => $documentId,
        ])->get()->getRowArray();
        if (!$document) return $this->failNotFound('Document not found.');
        $this->insert($db, 'audit_logs', [
            'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'entity_type' => 'admission_document', 'entity_id' => $document['id'],
            'action' => 'admission.document_downloaded', 'created_at' => date('Y-m-d H:i:s'),
        ]);
        // Download as an opaque attachment. Never render applicant-provided data inline.
        return $this->response->setContentType('application/octet-stream')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $document['original_name'] . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($document['contents']);
    }

    private function intakeYears(int $tenant, bool $public): array
    {
        $query = db_connect()->table('academic_years y')
            ->join('admission_intakes i', 'i.academic_year_id=y.id AND i.tenant_id=y.tenant_id', 'left')
            ->where('y.tenant_id', $tenant)->orderBy('y.starts_on', 'DESC');
        if ($public) {
            $query->select('y.id, y.name')->where('i.is_open', 1)->where('y.status !=', 'closed');
        } else {
            $query->select('y.id, y.name, y.status, COALESCE(i.is_open, 0) AS is_open');
        }
        return $query->get()->getResultArray();
    }

    private function publicTenant(mixed $slug): ?array
    {
        $tenant = is_string($slug) && preg_match('/\A[a-z0-9_-]{1,100}\z/i', $slug) ? (new AuthService())->activeTenant($slug) : null;
        return $tenant && \App\Services\ModuleAccess::enabled((int) $tenant['id'], 'admissions') ? $tenant : null;
    }

    private function allowPublicRequest(string $action, int $limit): bool
    {
        $db = db_connect();
        $window = intdiv(time(), 300) * 300;
        $key = hash('sha256', $action . ':' . $this->request->getIPAddress());
        $db->query(
            'INSERT INTO admission_request_windows (client_key, window_start, hits) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = LEAST(hits + 1, ?)',
            [$key, $window, $limit + 1]
        );
        $db->query('DELETE FROM admission_request_windows WHERE window_start < ? LIMIT 50', [$window - 3600]);
        $row = $db->table('admission_request_windows')->where(['client_key' => $key, 'window_start' => $window])->get()->getRowArray();
        return (int) $row['hits'] <= $limit;
    }

    private function submitApplication(array $identity, bool $public, ?int $enquiryId=null)
    {
        $data = $this->request->getJSON(true);
        $rules = [
            'applicant_name' => 'required|min_length[2]|max_length[180]',
            'applicant_email' => 'required|valid_email|max_length[254]',
            'date_of_birth' => 'permit_empty|valid_date[Y-m-d]',
            'requested_grade' => 'required|max_length[40]', 'academic_year_id' => 'required|is_natural_no_zero',
            'guardian_name' => 'permit_empty|max_length[180]', 'relationship' => 'permit_empty|max_length[40]',
            'guardian_email' => 'permit_empty|valid_email|max_length[254]', 'guardian_phone' => 'permit_empty|max_length[40]',
        ];
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, $rules)) return $this->failValidationErrors($this->validator->getErrors());
        try{$requiredTypes=EnquiryJourney::documentTypes($data['required_document_types']??[]);}catch(DomainException $error){return $this->fail($error->getMessage(),400);}
        if($public&&$requiredTypes)return $this->failValidationErrors(['required_document_types'=>'Only institution staff can set document requirements.']);
        if($enquiryId!==null&&!is_int($data['enquiry_revision']??null))return $this->failValidationErrors(['enquiry_revision'=>'Supply the current enquiry revision.']);
        $birth = ($data['date_of_birth'] ?? '') ?: null;
        if ($birth !== null && $birth > date('Y-m-d')) {
            return $this->failValidationErrors(['date_of_birth' => 'Date of birth cannot be in the future.']);
        }
        $guardian = array_map(static fn ($field) => trim($data[$field] ?? ''), ['guardian_name', 'relationship', 'guardian_email', 'guardian_phone']);
        [$guardianName, $relationship, $email, $phone] = $guardian;
        if (array_filter($guardian) && (!$guardianName || !$relationship || (!$email && !$phone))) {
            return $this->failValidationErrors(['guardian_name' => 'Enter the guardian name, relationship, and at least one contact method.']);
        }

        $tenant = $identity['tenant_id'];
        $db = db_connect();
        if (!$db->table('academic_years')->where(['id' => $data['academic_year_id'], 'tenant_id' => $tenant])->countAllResults()) {
            return $this->failNotFound('Academic year not found.');
        }
        return $this->transaction($db, function () use ($db, $identity, $tenant, $data, $birth, $guardianName, $relationship, $email, $phone, $public,$requiredTypes,$enquiryId) {
            $conversionHash=null;
            if($enquiryId!==null){
                $enquiry=$db->query('SELECT * FROM admission_enquiries WHERE id=? AND tenant_id=? FOR UPDATE',[$enquiryId,$tenant])->getRowArray();
                if(!$enquiry)throw new DomainException('Enquiry not found.',404);
                $payload=array_intersect_key($data,array_flip(['applicant_name','applicant_email','date_of_birth','requested_grade','academic_year_id','guardian_name','relationship','guardian_email','guardian_phone','required_document_types','custom_forms']));
                $canonical=function($value)use(&$canonical){if(!is_array($value))return $value;if(!array_is_list($value))ksort($value);return array_map($canonical,$value);};
                $conversionHash=hash('sha256',json_encode($canonical($payload),JSON_THROW_ON_ERROR));
                if($enquiry['application_id']){if(!hash_equals($enquiry['conversion_hash'],$conversionHash))throw new DomainException('This enquiry is already converted with different application details.',409);$existing=$db->table('admission_applications')->select('id,application_number,status')->where(['id'=>$enquiry['application_id'],'tenant_id'=>$tenant])->get()->getRowArray();return $this->respond($existing+['replayed'=>true]);}
                if((int)$enquiry['revision']!==$data['enquiry_revision'])throw new DomainException('The enquiry changed. Reload before converting.',409);
                if($enquiry['status']!=='counselled')throw new DomainException('Record contact and counselling before converting this enquiry.',409);
                $conversionYear=$db->query('SELECT id,status FROM academic_years WHERE id=? AND tenant_id=? FOR UPDATE',[$data['academic_year_id'],$tenant])->getRowArray();
                if(!$conversionYear||$conversionYear['status']==='closed')throw new DomainException('Choose an academic year that is not closed.',409);
                if($db->table('admission_applications')->where(['tenant_id'=>$tenant,'academic_year_id'=>$data['academic_year_id'],'applicant_email'=>strtolower($data['applicant_email'])])->whereIn('status',['submitted','admitted'])->countAllResults())throw new DomainException('An active application already exists for this email and academic year. Review it in Admissions.',409);
            }
            if ($public) {
                $intake = $db->query(
                    'SELECT i.is_open FROM admission_intakes i
                     JOIN academic_years y ON y.id=i.academic_year_id AND y.tenant_id=i.tenant_id
                     WHERE i.tenant_id=? AND i.academic_year_id=? AND y.status != ? FOR UPDATE',
                    [$tenant, $data['academic_year_id'], 'closed']
                )->getRowArray();
                if (!$intake || !(int) $intake['is_open']) {
                    throw new DomainException('This academic year is not accepting applications.', 409);
                }
            }
            $now = date('Y-m-d H:i:s');
            $number = 'ADM-' . strtoupper(bin2hex(random_bytes(8)));
            $code = ($public||$enquiryId!==null) ? bin2hex(random_bytes(24)) : null;
            $id = $this->insert($db, 'admission_applications', [
                'tenant_id' => $tenant, 'application_number' => $number, 'applicant_name' => trim($data['applicant_name']),
                'applicant_email' => strtolower($data['applicant_email']), 'date_of_birth' => $birth,
                'requested_grade' => trim($data['requested_grade']), 'academic_year_id' => $data['academic_year_id'],
                'status' => 'submitted', 'submitted_at' => $now, 'created_at' => $now,
                'tracking_hash' => $code === null ? null : hash('sha256', $code),
                'required_document_types'=>json_encode($requiredTypes,JSON_THROW_ON_ERROR),
            ]);
            if ($guardianName) {
                $this->insert($db, 'admission_guardians', [
                    'tenant_id' => $tenant, 'application_id' => $id, 'guardian_name' => $guardianName,
                    'relationship' => $relationship, 'email' => $email ?: null, 'phone' => $phone ?: null,
                ]);
            }
            $this->recordStatus($db, $identity, $id, null, 'submitted', null);
            if (!$public) \App\Services\DynamicForms::capture($identity,'admission',(int)$id,$data['custom_forms']??[]);
            if($enquiryId!==null){$db->table('admission_enquiries')->where('id',$enquiryId)->update(['application_id'=>$id,'conversion_hash'=>$conversionHash,'status'=>'converted','active_key'=>null,'follow_up_at'=>null,'revision'=>(int)$enquiry['revision']+1,'updated_at'=>$now]);EnquiryJourney::event($tenant,$enquiryId,$identity['user_id'],'converted','Application '.$number);}
            $result = ['application_number' => $number, 'status' => 'submitted'];
            return $this->respondCreated($public ? $result + ['tracking_code' => $code] : $result + ['id' => $id]+($enquiryId!==null?['tracking_code'=>$code]:[]));
        });
    }

    public function feeQuote($id)
    {
        $this->response->setHeader('Cache-Control','no-store');
        if(strlen($this->request->getBody())>300000)return $this->fail('Request exceeds 300 KB.',413);
        $identity=$this->manager();if(!$identity)return $this->failForbidden();
        if(!ModuleAccess::enabled((int)$identity['tenant_id'],'finance'))return $this->failForbidden('Finance is not enabled for this workspace.');
        $data=$this->request->getJSON(true);
        if(!is_array($data)||array_diff(array_keys($data),['plan_id','revision','start_on','issued_on'])||!is_int($data['plan_id']??null))return $this->failValidationErrors(['fee_plan'=>'Choose a plan, revision and schedule dates.']);
        try{
            $application=db_connect()->table('admission_applications')->select('applicant_name,status')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();
            if(!$application)return $this->failNotFound('Application not found.');
            if($application['status']!=='submitted')return $this->fail('This application has already been decided.',409);
            $quote=FeePlans::schedule(FeePlans::plan($identity,$data['plan_id']),$data);
            return $this->respond($quote+['applicant_name'=>$application['applicant_name']]);
        }catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
    }

    public function decide($id)
    {
        $this->response->setHeader('Cache-Control','no-store');
        if(strlen($this->request->getBody())>300000)return $this->fail('Request exceeds 300 KB.',413);
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if(array_diff(array_keys($data),['decision','note','section_id','enrolled_on','student_number','password','request_key','fee_plan','custom_forms']))return $this->failValidationErrors(['body'=>'Unsupported decision properties.']);
        if(isset($data['password'])&&(!is_string($data['password'])||strlen($data['password'])>72))return $this->failValidationErrors(['password'=>'Use a password no longer than 72 bytes.']);
        if(isset($data['request_key'])&&(!is_string($data['request_key'])||!preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/',$data['request_key'])))return $this->failValidationErrors(['request_key'=>'Use a stable request key of 8 to 64 characters.']);
        $fee=$data['fee_plan']??null;
        if(array_key_exists('fee_plan',$data)&&(!is_array($fee)||array_diff(array_keys($fee),['plan_id','revision','start_on','issued_on','confirmed','custom_forms'])||!is_int($fee['plan_id']??null)||($fee['confirmed']??null)!==true||!isset($data['request_key'])||($data['decision']??null)!=='admit'))return $this->failValidationErrors(['fee_plan'=>'Review and confirm a fee plan for an admission, with a stable request key.']);
        if($fee&&!ModuleAccess::enabled((int)$identity['tenant_id'],'finance'))return $this->failForbidden('Finance is not enabled for this workspace.');
        $rules = ['decision' => 'required|in_list[admit,reject]', 'note' => 'permit_empty|max_length[2000]'];
        if (($data['decision'] ?? '') === 'admit') {
            $rules += [
                'section_id' => 'required|is_natural_no_zero', 'enrolled_on' => 'required|valid_date[Y-m-d]',
                'student_number' => 'permit_empty|max_length[60]', 'password' => 'permit_empty|min_length[12]|max_length[72]',
            ];
        } else {
            $rules['note'] = 'required|max_length[2000]';
        }
        if (!$this->validateData($data, $rules)) return $this->failValidationErrors($this->validator->getErrors());

        $tenant = $identity['tenant_id'];
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $tenant, $id, $data) {
            // Use the same lock order as ordinary fee assignments before acquiring admission/enrollment locks.
            if(isset($data['fee_plan']))FeePlans::lock((int)$tenant);
            $application = $db->query(
                'SELECT * FROM admission_applications WHERE id = ? AND tenant_id = ? FOR UPDATE', [$id, $tenant]
            )->getRowArray();
            if (!$application) throw new DomainException('Application not found.', 404);
            $canonical=function($value)use(&$canonical){if(!is_array($value))return $value;if(!array_is_list($value))ksort($value);return array_map($canonical,$value);};
            // Store a slow salted verifier, never a reusable password/request digest.
            $hash=hash('sha256',json_encode($canonical($data),JSON_THROW_ON_ERROR));
            if ($application['status'] !== 'submitted') {
                if(isset($data['request_key'])&&hash_equals($application['decision_request_key']??'',$data['request_key'])&&password_verify($hash,$application['decision_request_hash']??''))return $this->respond(['status'=>$application['status'],'enrollment_id'=>$application['enrollment_id'],'fee_plan_assignment_id'=>$application['fee_plan_assignment_id'],'replayed'=>true]);
                throw new DomainException('This application has already been decided. Reload to see its outcome.',409);
            }
            $status = $data['decision'] === 'admit' ? 'admitted' : 'rejected';
            if($status==='admitted'){foreach(EnquiryJourney::documentChecklist($application) as $requirement)if(!$requirement['accepted'])throw new DomainException('Accept all required documents before admitting this applicant.',409);}
            $enrollment = $status === 'admitted' ? $this->enroll($db, $tenant, $application, $data, $identity) : null;
            $assignment=null;
            if(isset($data['fee_plan'])){
                $learner=$db->table('enrollments')->select('student_id')->where(['id'=>$enrollment,'tenant_id'=>$tenant])->get()->getRowArray();
                $fee=$data['fee_plan'];$planId=$fee['plan_id'];unset($fee['plan_id']);
                $fee['student_id']=(int)$learner['student_id'];$fee['request_key']='admission_'.hash('sha256',$id.':'.$data['request_key']);$fee['request_key']=substr($fee['request_key'],0,64);
                $assignment=FeePlans::assign($identity,$planId,$fee)['id'];
            }
            if (!$db->table('admission_applications')->where(['id' => $id, 'tenant_id' => $tenant])->update([
                'fee_plan_assignment_id'=>$assignment,'decision_request_key'=>$data['request_key']??null,'decision_request_hash'=>isset($data['request_key'])?password_hash($hash,PASSWORD_DEFAULT):null,
                'status' => $status, 'reviewed_by_user_id' => $identity['user_id'],
                'reviewed_at' => date('Y-m-d H:i:s'), 'enrollment_id' => $enrollment,
            ])) {
                throw new RuntimeException('The decision could not be saved.');
            }
            $this->recordStatus($db, $identity, (int) $id, 'submitted', $status, ($data['note'] ?? '') ?: null);
            return $this->respond(['status' => $status, 'enrollment_id' => $enrollment,'fee_plan_assignment_id'=>$assignment,'replayed'=>false]);
        });
    }

    private function enroll(BaseConnection $db, int $tenant, array $application, array $data, array $identity): int
    {
        $section = $db->query(
            'SELECT s.capacity, c.academic_year_id, c.grade_level, y.status AS year_status FROM sections s
             JOIN classes c ON c.id = s.class_id AND c.tenant_id = s.tenant_id
             JOIN academic_years y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id
             WHERE s.id = ? AND s.tenant_id = ? FOR UPDATE',
            [$data['section_id'], $tenant]
        )->getRowArray();
        if (!$section) throw new DomainException('Section not found.', 404);
        if($section['year_status']==='closed')throw new DomainException('A closed academic year cannot receive admission enrollments.',409);
        if ((int) $section['academic_year_id'] !== (int) $application['academic_year_id']
            || strcasecmp($section['grade_level'], $application['requested_grade']) !== 0) {
            throw new DomainException('Choose a section in the requested academic year and grade.', 400);
        }

        $account = $db->table('users u')->select('u.id, u.status, p.id AS student_id')
            ->join('student_profiles p', 'p.user_id=u.id AND p.tenant_id=u.tenant_id', 'left')
            ->where(['u.tenant_id' => $tenant, 'u.email' => $application['applicant_email']])->get()->getRowArray();
        if ($account && (!$account['student_id'] || $account['status'] !== 'active')) {
            throw new DomainException('The email belongs to an account that cannot be enrolled as a student.', 409);
        }
        $key = ['tenant_id' => $tenant, 'section_id' => $data['section_id']];
        if ($account) {
            $existing = $db->table('enrollments')->where($key + ['student_id' => $account['student_id']])->get()->getRowArray();
            if ($existing && $existing['status'] === 'active') return (int) $existing['id'];
            if ($existing) throw new DomainException('This student has an inactive enrollment in the section.', 409);
        }
        if ($db->table('enrollments')->where($key + ['status' => 'active'])->countAllResults() >= (int) $section['capacity']) {
            throw new DomainException('The selected section is at capacity.', 409);
        }
        $studentId = $account['student_id'] ?? null;
        if (!$studentId) {
            if (trim($data['student_number'] ?? '') === '' || ($data['password'] ?? '') === '') {
                throw new DomainException('Student number and temporary password are required for a new student.', 400);
            }
            $student = (new StudentProvisioner($db))->create($tenant, [
                'email' => $application['applicant_email'], 'display_name' => $application['applicant_name'],
                'date_of_birth' => $application['date_of_birth'], 'password' => $data['password'],
                'student_number' => trim($data['student_number']),
            ]);
            $studentId = $student['id'];
            DynamicForms::capture($identity,'learner',(int)$studentId,$data['custom_forms']??[]);
        }
        return $this->insert($db, 'enrollments', $key + [
            'student_id' => $studentId, 'enrolled_on' => $data['enrolled_on'], 'status' => 'active',
        ]);
    }

    private function recordStatus(BaseConnection $db, array $identity, int $id, ?string $from, string $to, ?string $note): void
    {
        $now = date('Y-m-d H:i:s');
        $this->insert($db, 'admission_status_history', [
            'tenant_id' => $identity['tenant_id'], 'application_id' => $id, 'actor_user_id' => $identity['user_id'],
            'from_status' => $from, 'to_status' => $to, 'note' => $note, 'created_at' => $now,
        ]);
        $this->insert($db, 'audit_logs', [
            'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'action' => 'admission.' . $to, 'entity_type' => 'admission_application', 'entity_id' => $id, 'created_at' => $now,
        ]);
    }

    private function transaction(BaseConnection $db, callable $operation)
    {
        if (!$db->transBegin()) return $this->failServerError('Could not start the admissions transaction.');
        $committed = false;
        try {
            $response = $operation();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $response : $this->failServerError('The application could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } catch (RuntimeException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail('An enrollment, student email or student number already exists.', 409);
            log_message('error','Admission transaction failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);
            return $this->failServerError('The application could not be saved. Refresh and retry.');
        } catch(\Throwable $error){
            log_message('error','Admission transaction failed: {kind} ({code})',['kind'=>get_class($error),'code'=>$error->getCode()]);
            return $this->failServerError('The application could not be saved. Refresh and retry.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function insert(BaseConnection $db, string $table, array $row): int
    {
        if (!$db->table($table)->insert($row)) {
            throw new RuntimeException('The admissions record could not be saved.', (int) $db->error()['code']);
        }
        return (int) $db->insertID();
    }

    private function manager(): ?array
    {
        $this->response->setHeader('Cache-Control','no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
}
