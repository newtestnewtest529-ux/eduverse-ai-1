<?php
namespace App\Services;

use DomainException;

final class DynamicForms
{
    public static function manager(array $identity): bool { return in_array($identity['role'],['organization_owner','platform_admin'],true); }
    public static function manages(array $identity, array $form): bool
    {
        return AuthService::isPlatformOperator($identity) || (self::manager($identity) && $form['scope'] === 'workspace' && (int)$form['tenant_id'] === (int)$identity['tenant_id']);
    }
    public static function form(array $identity, int $id, bool $manage = false, bool $historical = false): array
    {
        $form = db_connect()->table('dynamic_forms')->where('id',$id)->get()->getRowArray();
        if (!$form) throw new DomainException('Form not found.',404);
        if ($manage) { if (!self::manages($identity,$form)) throw new DomainException('Form administration is not permitted.',403); return $form; }
        $module=['invoice'=>'finance','admission'=>'admissions'][$form['context']]??null;
        if($module&&!ModuleAccess::enabled($identity['tenant_id'],$module))throw new DomainException('The form’s linked module is not enabled for this workspace.',403);
        if (($form['archived']&&!$historical) || !$form['published_version_id'] || !db_connect()->table('dynamic_form_assignments')->where(['form_id'=>$id,'tenant_id'=>$identity['tenant_id'],'enabled'=>1])->countAllResults()) throw new DomainException('This form is not available in your workspace.',404);
        $definition = self::version((int)$form['published_version_id'])['definition'];
        if (!in_array($identity['role'],$definition['roles'],true) && !self::manager($identity)) throw new DomainException('Your role cannot access this form.',403);
        return $form;
    }
    public static function version(int $id): array
    {
        $row = db_connect()->table('dynamic_form_versions')->where('id',$id)->get()->getRowArray();
        if (!$row) throw new DomainException('Form version not found.',404);
        $row['definition'] = json_decode($row['definition'],true,512,JSON_THROW_ON_ERROR);
        $defaults=function(array $fields,array $roles)use(&$defaults):array{foreach($fields as &$field){$field['viewRoles']??=$roles;$field['editRoles']??=$roles;if($field['type']==='repeatable')$field['fields']=$defaults($field['fields'],$field['viewRoles']);}return $fields;};
        $row['definition']['fields']=$defaults($row['definition']['fields'],$row['definition']['roles']);return $row;
    }
    public static function forRole(array $schema, string $role): array
    {
        $allSections=array_column($schema['fields'],'section');
        $schema['fields'] = array_values(array_filter($schema['fields'],fn($field)=>in_array($role,$field['viewRoles'] ?? DynamicFormSchema::ROLES,true)));
        if(isset($schema['sections'])){$shown=array_column($schema['fields'],'section');$schema['sections']=array_values(array_filter($schema['sections'],fn($section)=>!in_array($section['id'],$allSections,true)||in_array($section['id'],$shown,true)));}
        foreach ($schema['fields'] as &$field) if ($field['type'] === 'repeatable') $field['fields'] = self::forRole(['fields'=>$field['fields']],$role)['fields'];
        return $schema;
    }
    /** Keep original validation rules while applying current field-access restrictions. */
    public static function secureVersion(int $form,int $version):array
    {
        $old=self::version($version);$current=db_connect()->table('dynamic_forms')->select('published_version_id')->where('id',$form)->get()->getRowArray();
        if(!$current||!$current['published_version_id']||(int)$current['published_version_id']===$version)return $old;
        $latest=self::version((int)$current['published_version_id'])['definition'];
        $merge=function(array $fields,array $policies)use(&$merge):array{$map=array_column($policies,null,'id');foreach($fields as &$field)if(isset($map[$field['id']])){$policy=$map[$field['id']];$field['viewRoles']=array_values(array_intersect($field['viewRoles'],$policy['viewRoles']));$field['editRoles']=array_values(array_intersect($field['editRoles'],$policy['editRoles']));if($field['type']==='repeatable')$field['fields']=$merge($field['fields'],$policy['fields']);}return $fields;};
        $old['definition']['fields']=$merge($old['definition']['fields'],$latest['fields']);return $old;
    }
    public static function referenceQuery(array $identity, string $kind)
    {
        $db = db_connect();
        if (!in_array($identity['role'],['organization_owner','platform_admin','teacher'],true)) throw new DomainException('Your role cannot use record lookups.',403);
        if ($kind === 'learners') {
            $query = $db->table('student_profiles p')->select('p.id,u.display_name AS label')->join('users u','u.id=p.user_id AND u.tenant_id=p.tenant_id')->where('p.tenant_id',$identity['tenant_id']);
            return (new TeachingAccess())->visibleStudents($identity,$query);
        }
        if ($kind === 'programs' || $kind === 'batches') {
            $query = $db->table($kind === 'programs' ? 'classes p' : 'sections p')->select('p.id,p.name AS label')->where('p.tenant_id',$identity['tenant_id']);
            if ($identity['role'] === 'teacher') $query->whereIn('p.id',(new TeachingAccess())->assignments($identity)->select($kind === 'programs' ? 'tc.id' : 'ta.section_id'));
            return $query;
        }
        throw new DomainException('Unknown lookup source.',400);
    }
    public static function referenceAllowed(array $identity, string $kind, int $id): bool { return self::referenceQuery($identity,$kind)->where('p.id',$id)->countAllResults() > 0; }
    public static function entity(array $identity, string $context, mixed $id): ?int
    {
        if ($context === 'standalone') { if ($id !== null) throw new DomainException('Standalone forms do not accept a linked record.',400); return null; }
        $allowed=self::manager($identity)||($context==='invoice'&&$identity['role']==='accountant')||($context==='course'&&$identity['role']==='teacher');
        if (!$allowed) throw new DomainException('Your role cannot supplement this record type.',403);
        $tables = ['learner'=>'student_profiles','admission'=>'admission_applications','course'=>'courses','batch'=>'sections','invoice'=>'fee_invoices'];
        $module = ['admission'=>'admissions','invoice'=>'finance'][$context] ?? null;
        if ($module && !ModuleAccess::enabled($identity['tenant_id'],$module)) throw new DomainException('The linked module is not enabled.',403);
        if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || !isset($tables[$context]) || !db_connect()->table($tables[$context])->where(['id'=>(int)$id,'tenant_id'=>$identity['tenant_id']])->countAllResults()) throw new DomainException('Choose an existing record in your workspace.',404);
        if($context==='course'&&$identity['role']==='teacher'&&!db_connect()->table('courses')->where(['id'=>(int)$id,'tenant_id'=>$identity['tenant_id'],'instructor_user_id'=>$identity['user_id']])->countAllResults())throw new DomainException('Course not found.',404);
        return (int)$id;
    }
    public static function entry(array $identity, int $id): array
    {
        $entry = db_connect()->table('dynamic_form_entries')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();
        if (!$entry) throw new DomainException('Submission not found.',404);
        self::form($identity,(int)$entry['form_id'],false,true);
        if (!self::manager($identity) && (int)$entry['user_id'] !== (int)$identity['user_id']) throw new DomainException('Submission not found.',404);
        $entry['data'] = json_decode($entry['data'],true,512,JSON_THROW_ON_ERROR); return $entry;
    }
    public static function audit(array $identity, string $action, int $id, array $metadata=[]): void
    {
        $tenant=$identity['tenant_id'];
        if(in_array($action,['form.created','form.draft_updated','form.published'],true))$tenant=(int)(db_connect()->table('dynamic_forms')->select('tenant_id')->where('id',$id)->get()->getRowArray()['tenant_id']??$tenant);
        if($tenant!==$identity['tenant_id'])$metadata['acting_tenant_id']=$identity['tenant_id'];
        if (!db_connect()->table('audit_logs')->insert(['tenant_id'=>$tenant,'actor_user_id'=>$identity['user_id'],'action'=>$action,'entity_type'=>'dynamic_form','entity_id'=>$id,'metadata'=>$metadata?json_encode($metadata,JSON_THROW_ON_ERROR):null,'created_at'=>gmdate('Y-m-d H:i:s')])) throw new \RuntimeException('Form change could not be audited.');
    }
    public static function syncFiles(array $identity,int $entry,array $fields,array $values):void
    {
        $db=db_connect();$db->table('dynamic_form_entry_files')->where(['entry_id'=>$entry,'tenant_id'=>$identity['tenant_id']])->delete();$ids=[];
        foreach($fields as $field)if($field['type']==='upload')foreach($values[$field['id']]??[] as $file)$ids[$file]=true;
        foreach(array_keys($ids) as $file)if(!$db->table('dynamic_form_entry_files')->insert(['entry_id'=>$entry,'tenant_id'=>$identity['tenant_id'],'file_id'=>$file]))throw new \RuntimeException('File associations could not be saved.');
    }
    /** Runs inside the caller's core-record transaction; no partial learner/custom insertion. */
    public static function capture(array $identity, string $context, int $entity, mixed $submitted): void
    {
        if (!is_array($submitted ?? [])) throw new DomainException('Custom form data must be an object keyed by form ID.',400);
        $forms = db_connect()->table('dynamic_forms f')->select('f.id,f.published_version_id')->join('dynamic_form_assignments a','a.form_id=f.id')->where(['a.tenant_id'=>$identity['tenant_id'],'a.enabled'=>1,'f.context'=>$context,'f.archived'=>0])->where('f.published_version_id IS NOT NULL')->get()->getResultArray();
        if (array_diff(array_map('strval',array_keys($submitted ?? [])),array_map('strval',array_column($forms,'id')))) throw new DomainException('Unknown custom form.',400);
        foreach ($forms as $form) {
            $locked=db_connect()->query('SELECT published_version_id FROM dynamic_forms WHERE id=? FOR UPDATE',[$form['id']])->getRowArray();
            $available=self::form($identity,(int)$form['id']);$form['published_version_id']=$locked['published_version_id'];
            $version = self::version((int)$form['published_version_id']); $schema = $version['definition'];
            if (!in_array($identity['role'],$schema['roles'],true)) {if(isset($submitted[$form['id']]))throw new DomainException('Your role cannot submit this supplemental form.',403);continue;}
            $input = $submitted[$form['id']] ?? ['version_id'=>(int)$version['id'],'data'=>[]];
            if (!is_array($input) || (int)($input['version_id'] ?? 0) !== (int)$version['id']) throw new DomainException('A custom form changed. Reload its fields before saving.',409);
            $values = DynamicFormSchema::validate($schema['fields'],$input['data'] ?? [],$identity,(int)$form['id'],(int)$version['id']);
            if (!db_connect()->table('dynamic_form_entries')->insert(['tenant_id'=>$identity['tenant_id'],'form_id'=>$form['id'],'version_id'=>$version['id'],'user_id'=>$identity['user_id'],'entity_id'=>$entity,'data'=>json_encode((object)$values,JSON_THROW_ON_ERROR),'status'=>($schema['review']??'none')==='manager'?'pending':'submitted','request_key'=>'entity-'.$entity,'request_hash'=>hash('sha256',json_encode($values,JSON_THROW_ON_ERROR)),'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')])) throw new \RuntimeException('Custom form values could not be saved.');
            $entryId=(int)db_connect()->insertID();self::syncFiles($identity,$entryId,$schema['fields'],$values);
            self::audit($identity,'form.entry_created',(int)$form['id'],['entry_id'=>$entryId,'version_id'=>(int)$version['id']]);
        }
    }
}
