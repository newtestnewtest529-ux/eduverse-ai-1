<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,DynamicForms,DynamicFormSchema,FormUploadProcessor};
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class DynamicFormFilesController extends ResourceController
{
    protected $format='json';
    public function upload($formId)
    {
        $identity=(new AuthService())->authenticate($this->request);$this->response->setHeader('Cache-Control','no-store');
        try {
            $form=DynamicForms::form($identity,(int)$formId);$entryId=$this->request->getPost('entry_id');
            $entry=$entryId?DynamicForms::entry($identity,(int)$entryId):null;
            if($entry && (int)$entry['form_id']!==(int)$formId)throw new DomainException('Submission not found.',404);
            $version=DynamicForms::secureVersion((int)$formId,(int)($entry['version_id']??$form['published_version_id']));
            if(!in_array($identity['role'],$version['definition']['roles'],true))throw new DomainException('Your role cannot submit files to this form.',403);
            $fieldId=$this->request->getPost('field_id');$field=null;
            foreach($version['definition']['fields'] as $item)if($item['id']===$fieldId)$field=$item;
            if(!$field || $field['type']!=='upload' || !in_array($identity['role'],$field['viewRoles']??DynamicFormSchema::ROLES,true) || !in_array($identity['role'],$field['editRoles']??DynamicFormSchema::ROLES,true))throw new DomainException('This upload field is unavailable.',403);
            if(!service('throttler')->check('form-upload-'.$identity['tenant_id'],30,60))throw new DomainException('Too many uploads. Try again in a minute.',429);
            $policy=$field['upload'];$file=$this->request->getFile('file');
            if(!$file || !$file->isValid() || $file->getSize()<1 || $file->getSize()>($policy['maxMb']??4)*1024*1024)throw new DomainException('Choose a file within the configured size limit.',400);
            $extension=strtolower(pathinfo($file->getClientName(),PATHINFO_EXTENSION));if($extension==='jpg')$extension='jpeg';
            $processed=FormUploadProcessor::process($file->getTempName(),$extension,$policy);
            $name=substr(preg_replace('/[^a-zA-Z0-9._ -]/','_',pathinfo(basename(str_replace('\\','/',$file->getClientName())),PATHINFO_FILENAME)),0,140).'.'.$processed['extension'];
            $db=db_connect();$db->transBegin();$committed=false;
            try {
                $db->query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$identity['tenant_id']])->getRowArray();
                $used=(int)($db->table('dynamic_form_files')->selectSum('bytes','n')->where('tenant_id',$identity['tenant_id'])->get()->getRowArray()['n']??0);
                if($used+strlen($processed['contents'])>50*1024*1024)throw new DomainException('Workspace custom-form upload storage has reached its 50 MB limit. Remove unused files or contact the platform owner.',409);
                $db->table('dynamic_form_files')->insert(['tenant_id'=>$identity['tenant_id'],'form_id'=>$formId,'version_id'=>$version['id'],'user_id'=>$identity['user_id'],'field_id'=>$fieldId,'filename'=>$name,'mime'=>$processed['mime'],'bytes'=>strlen($processed['contents']),'checksum'=>hash('sha256',$processed['contents']),'contents'=>$processed['contents'],'processing'=>$processed['processing'],'created_at'=>gmdate('Y-m-d H:i:s')]);
                $id=(int)$db->insertID();DynamicForms::audit($identity,'form.file_uploaded',(int)$formId);
                $committed=$db->transStatus()&&$db->transCommit();if(!$committed)return $this->failServerError('File could not be saved.');
                return $this->respond(['id'=>$id,'name'=>$name,'bytes'=>strlen($processed['contents']),'mime'=>$processed['mime'],'processing'=>$processed['processing']]);
            }finally{if(!$committed)$db->transRollback();}
        }catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
    }
    private function file(int $id): array
    {
        $identity=(new AuthService())->authenticate($this->request);$this->response->setHeader('Cache-Control','no-store');
        $file=db_connect()->table('dynamic_form_files')->select('id,tenant_id,form_id,version_id,user_id,field_id,filename,mime,bytes,processing,created_at')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();
        if(!$file)throw new DomainException('File not found.',404);
        DynamicForms::form($identity,(int)$file['form_id'],false,true);
        $schema=DynamicForms::secureVersion((int)$file['form_id'],(int)$file['version_id'])['definition'];$field=null;
        foreach($schema['fields'] as $item)if($item['id']===$file['field_id'])$field=$item;
        if(!$field || !in_array($identity['role'],$field['viewRoles']??DynamicFormSchema::ROLES,true))throw new DomainException('File not found.',404);
        // Bind JSON paths explicitly; field IDs are schema-validated identifiers.
        $rows=db_connect()->query('SELECT e.id,e.user_id,e.data FROM dynamic_form_entry_files l JOIN dynamic_form_entries e ON e.id=l.entry_id AND e.tenant_id=l.tenant_id WHERE l.tenant_id=? AND l.file_id=? LIMIT 1',[$identity['tenant_id'],$id])->getResultArray();
        if($rows){$entry=$rows[0];$values=json_decode($entry['data'],true);if((!DynamicForms::manager($identity)&&(int)$entry['user_id']!==(int)$identity['user_id'])||!DynamicFormSchema::visible($field,$values,$identity['role']))throw new DomainException('File not found.',404);}
        elseif((int)$file['user_id']!==(int)$identity['user_id'])throw new DomainException('File not found.',404);
        return [$identity,$file];
    }
    public function download($id)
    {
        try {[, $file]=$this->file((int)$id);$row=db_connect()->table('dynamic_form_files')->select('contents')->where(['id'=>$file['id'],'tenant_id'=>$file['tenant_id']])->get()->getRowArray();if(!$row)throw new DomainException('File not found.',404);return $this->response->setHeader('Content-Type',$file['mime'])->setHeader('Content-Disposition','attachment; filename="'.$file['filename'].'"')->setHeader('X-Content-Type-Options','nosniff')->setBody($row['contents']);}
        catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode());}
    }
    public function info($id)
    {
        try{[, $file]=$this->file((int)$id);return $this->respond(['id'=>(int)$file['id'],'name'=>$file['filename'],'bytes'=>(int)$file['bytes'],'mime'=>$file['mime'],'processing'=>$file['processing']]);}
        catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode());}
    }
    public function remove($id)
    {
        $db=db_connect();$committed=false;if(!$db->transBegin())return $this->failServerError('File deletion could not start.');
        try{
            $identity=(new AuthService())->authenticate($this->request);$this->response->setHeader('Cache-Control','no-store');
            $file=$db->table('dynamic_form_files')->select('id,form_id,user_id')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id']])->get()->getRowArray();if(!$file)throw new DomainException('Unused upload not found.',404);
            $db->query('SELECT id FROM dynamic_forms WHERE id=? FOR UPDATE',[$file['form_id']])->getRowArray();
            if((int)$file['user_id']!==(int)$identity['user_id'])throw new DomainException('Only the uploader can remove an unused file.',403);
            $used=$db->table('dynamic_form_entry_files')->where(['file_id'=>$id,'tenant_id'=>$identity['tenant_id']])->countAllResults();
            $used += $db->table('dynamic_form_draft_files')->where('file_id',$id)->countAllResults();
            if($used)throw new DomainException('Remove this file from its saved submission or response draft before deleting the unused upload.',409);
            $db->table('dynamic_form_files')->where('id',$id)->delete();DynamicForms::audit($identity,'form.file_deleted',(int)$file['form_id']);$committed=$db->transStatus()&&$db->transCommit();return $committed?$this->respond(['deleted'=>true]):$this->failServerError('File deletion could not be saved.');
        }catch(DomainException $error){return $this->fail($error->getMessage(),$error->getCode());}
        finally{if(!$committed)$db->transRollback();}
    }
    public function unused()
    {
        $identity=(new AuthService())->authenticate($this->request);$this->response->setHeader('Cache-Control','no-store');
        $page=max(1,(int)$this->request->getGet('page'));$query=db_connect()->table('dynamic_form_files f')->select('f.id,f.filename AS name,f.bytes,f.mime,f.processing,f.created_at')->join('dynamic_form_entry_files l','l.file_id=f.id AND l.tenant_id=f.tenant_id','left')->join('dynamic_form_draft_files d','d.file_id=f.id','left')->where('d.file_id',null)->where(['f.tenant_id'=>$identity['tenant_id'],'f.user_id'=>$identity['user_id'],'l.file_id'=>null]);
        $total=(clone $query)->countAllResults();return $this->respond(['data'=>$query->orderBy('f.id','DESC')->limit(25,($page-1)*25)->get()->getResultArray(),'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total]]);
    }
}
