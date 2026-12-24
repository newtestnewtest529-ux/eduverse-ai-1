<?php
namespace App\Services;

/** Curated starting points; copied into ordinary validated drafts before publication. */
final class EducationFormTemplates
{
    public static function all(): array
    {
        $field=fn($id,$label,$type='text',$required=false,$section='details')=>compact('id','label','type','required','section');
        $contact=[$field('name','Full name','text',true)+['prefill'=>'current_user_name'],$field('email','Contact email','email',true)+['prefill'=>'current_user_email'],$field('phone','Contact phone','phone')];
        $audience=['organization_owner','platform_admin','student','guardian','parent'];
        $definitions=[
            'course-enquiry'=>['Course enquiry','Tell us what you would like to learn.',array_merge($contact,[$field('course','Course of interest','text',true,'request'),$field('availability','Preferred counselling time','datetime',false,'request'),$field('questions','Questions','textarea',false,'request')])],
            'parent-consent'=>['Parent consent','Review the activity information supplied by your institution before agreeing.',array_merge($contact,[$field('learner','Learner name','text',true,'request'),$field('activity','Activity name','text',true,'request'),$field('consent','I agree to the activity described by my institution','checkbox',true,'request')])],
            'scholarship-request'=>['Scholarship request','Explain your request. Your institution will confirm its review process.',array_merge($contact,[$field('course','Course or program','text',true,'request'),$field('reason','Reason for requesting support','textarea',true,'request'),$field('amount','Requested support amount','currency',false,'request')+['min'=>0]])],
            'transport-request'=>['Transport request','Share your preferred route for the institution to assess.',array_merge($contact,[$field('learner','Learner name','text',true,'request'),$field('pickup','Preferred pickup point','text',true,'request'),$field('notes','Accessibility or route notes','textarea',false,'request')])],
            'course-feedback'=>['Course feedback','Share feedback to help improve teaching.',[$field('course','Course or session','text',true),$field('rating','Overall rating','select',true)+['options'=>array_map(fn($n)=>['value'=>(string)$n,'label'=>$n.' / 5'],range(1,5))],$field('strengths','What worked well?','textarea',false,'request'),$field('improvements','What should improve?','textarea',false,'request')]],
            'teacher-onboarding'=>['Teacher onboarding','Collect supplementary teaching preferences. This form does not create accounts or assign permissions.',array_merge($contact,[$field('subjects','Teaching subjects','textarea',true,'request'),$field('experience','Teaching experience','textarea',false,'request'),$field('availability','Availability notes','textarea',false,'request')])],
        ];
        $result=[];
        foreach($definitions as $id=>[$title,$description,$fields]){
            $schema=['title'=>$title,'description'=>$description,'context'=>'standalone','presentation'=>'steps','roles'=>$id==='teacher-onboarding'?['organization_owner','platform_admin','teacher']:($id==='course-feedback'?array_merge($audience,['teacher']):$audience),'sections'=>[['id'=>'details','title'=>'Details'],['id'=>'request','title'=>'Additional information']],'fields'=>$fields];
            $result[]=['id'=>$id,'schema'=>DynamicFormSchema::definition($schema)];
        }
        return $result;
    }
}
