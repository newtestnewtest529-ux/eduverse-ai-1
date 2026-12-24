<?php
namespace App\Services;
use DomainException;
final class EnquiryJourney
{
    public const STATES=['new','contacted','counselled','closed','converted'];
    public static function staff(array $identity,bool $manager=false): void
    {
        if(!in_array($identity['role'],$manager?['organization_owner','platform_admin']:['organization_owner','platform_admin','teacher'],true))throw new DomainException('Enquiries require an authorized workspace staff member.',403);
        if(!ModuleAccess::enabled($identity['tenant_id'],'admissions'))throw new DomainException('Admissions is not enabled in this workspace.',403);
    }
    public static function query(array $identity)
    {
        self::staff($identity);$query=db_connect()->table('admission_enquiries')->where('tenant_id',$identity['tenant_id']);
        if($identity['role']==='teacher')$query->where('assigned_to',$identity['user_id']);
        return $query;
    }
    public static function event(int $tenant,int $enquiry,?int $actor,string $kind,?string $note=null): void
    {
        db_connect()->table('enquiry_events')->insert(['tenant_id'=>$tenant,'enquiry_id'=>$enquiry,'actor_user_id'=>$actor,'kind'=>$kind,'note'=>$note,'created_at'=>gmdate('Y-m-d H:i:s')]);
    }
    /** Public exposure is an explicit allowlist, never the complete internal schema. */
    public static function publicSchema(array $form,array $config,int $tenant): array
    {
        if($form['archived']||!$form['published_version_id']||$form['context']!=='standalone')throw new DomainException('The enquiry form is unavailable.',404);
        if(!db_connect()->table('dynamic_form_assignments')->where(['form_id'=>$form['id'],'tenant_id'=>$tenant,'enabled'=>1])->countAllResults())throw new DomainException('The enquiry form is unavailable.',404);
        if(($config['version_id']??null)!==(int)$form['published_version_id'])throw new DomainException('The enquiry form changed and needs institution review before publication.',404);
        $schema=DynamicForms::version((int)$form['published_version_id'])['definition'];
        $ids=$config['fields']??null;$mapping=$config['mapping']??null;
        if(!is_array($ids)||!array_is_list($ids)||!$ids||count($ids)>60||count(array_unique($ids,SORT_REGULAR))!==count($ids)||array_filter($ids,fn($v)=>!is_string($v)))throw new DomainException('Choose distinct public field IDs.',400);
        if(!is_array($mapping)||array_diff(array_keys($mapping),['name','email','phone','program']))throw new DomainException('Choose supported enquiry field mappings.',400);
        $map=array_column($schema['fields'],null,'id');$fields=[];
        foreach($ids as $id){
            $field=$map[$id]??null;
            if(!$field||in_array($field['type'],['upload','reference','repeatable'],true)||array_diff($schema['roles'],$field['viewRoles'])||array_diff($schema['roles'],$field['editRoles']))throw new DomainException('Public fields must be ordinary editable fields visible to the full form audience; private fields and file/record/group controls are excluded.',400);
            foreach(['visibleWhen','requiredWhen'] as $condition)if(isset($field[$condition])&&!in_array($field[$condition]['field'],$ids,true))throw new DomainException('Include each public field’s condition source.',400);
        }
        foreach(['name'=>['text'],'email'=>['email'],'phone'=>['phone','text'],'program'=>['text','select','radio']] as $key=>$types){
            $id=$mapping[$key]??null;
            if($id===null&&in_array($key,['phone','program'],true))continue;
            if(!is_string($id)||!in_array($id,$ids,true)||!in_array($map[$id]['type'],$types,true)||isset($map[$id]['visibleWhen']))throw new DomainException('Map name and email to unconditional compatible public fields; optional mappings must also be compatible.',400);
        }
        // Preserve original order so condition dependencies keep their meaning.
        foreach($schema['fields'] as $field)if(in_array($field['id'],$ids,true)){
            unset($field['prefill']);$field['viewRoles']=['public'];$field['editRoles']=['public'];
            if(in_array($field['id'],[$mapping['name'],$mapping['email']],true))$field['required']=true;
            $fields[]=$field;
        }
        $sections=array_values(array_filter($schema['sections'],fn($section)=>in_array($section['id'],array_column($fields,'section'),true)));
        return ['context'=>'standalone','title'=>$schema['title'],'description'=>$schema['description']??'','presentation'=>$schema['presentation']??'continuous','sections'=>$sections,'fields'=>$fields,'roles'=>['public']];
    }
    public static function publication(string $workspace,string $slug): array
    {
        $tenant=preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/',$workspace)?(new AuthService())->activeTenant($workspace):null;
        if(!$tenant||!ModuleAccess::enabled((int)$tenant['id'],'admissions'))throw new DomainException('The enquiry form is unavailable.',404);
        $publication=db_connect()->table('enquiry_publications')->where(['tenant_id'=>$tenant['id'],'slug'=>$slug,'enabled'=>1])->get()->getRowArray();
        if(!$publication||($publication['expires_at']&&$publication['expires_at']<=gmdate('Y-m-d H:i:s')))throw new DomainException('The enquiry form is unavailable or has expired.',404);
        $form=db_connect()->table('dynamic_forms')->where('id',$publication['form_id'])->get()->getRowArray();
        $publication['config']=json_decode($publication['config'],true);
        $publication['definition']=self::publicSchema($form,$publication['config'],(int)$tenant['id']);
        $publication['version_id']=(int)$form['published_version_id'];$publication['institution']=$tenant['name'];
        return $publication;
    }
    public static function documentTypes(mixed $types): array
    {
        if(!is_array($types)||!array_is_list($types)||count($types)>3||array_filter($types,fn($v)=>!is_string($v))||array_diff($types,['identity','academic_record','other'])||count(array_unique($types))!==count($types))throw new DomainException('Choose distinct required document types.',400);
        return $types;
    }
    public static function documentChecklist(array $application): array
    {
        $types=json_decode($application['required_document_types']??'[]',true)??[];
        $accepted=db_connect()->table('admission_documents')->select('document_type')->where(['tenant_id'=>$application['tenant_id'],'application_id'=>$application['id'],'review_status'=>'accepted'])->get()->getResultArray();
        return array_map(fn($type)=>['type'=>$type,'accepted'=>in_array($type,array_column($accepted,'document_type'),true)],$types);
    }
}
