<?php
// Standalone service regression checks: php tests/admissions-assistant.php
require __DIR__.'/../app/Services/AdmissionsAssistant.php';

use App\Services\AdmissionsAssistant as Assistant;

function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function rejects(mixed $value): void {
    try {
        Assistant::normalize($value);
    } catch (DomainException $e) {
        check($e->getCode() === 400, 'Wrong validation status');
        check(Assistant::publicAnswers($value) === [], 'Invalid configuration leaked publicly');
        return;
    }
    throw new RuntimeException('Invalid config accepted');
}
$item=['question'=>'What courses are available?','answer'=>'Ask our admissions office for the current list.'];
$valid=['enabled'=>true,'faqs'=>[$item]];
check(Assistant::normalize($valid)===$valid,'Valid configuration rejected');
check(Assistant::publicAnswers($valid)===[$item],'Approved public answers missing');
check(Assistant::publicAnswers(['enabled'=>false,'faqs'=>[$item]])===[],'Disabled answers leaked');
check(Assistant::publicAnswers(null)===[],'Legacy publication must be opt-in');
check(Assistant::normalize(['enabled'=>false,'faqs'=>[]])===['enabled'=>false,'faqs'=>[]],'Disabled empty config rejected');
$item2=['question'=>'  What about online courses? ','answer'=>' Online classes vary by course. '];
check(Assistant::normalize(['enabled'=>true,'faqs'=>[$item2]])['faqs'][0]['question']==='What about online courses?','Text not trimmed');
rejects(null);
rejects(['enabled'=>1,'faqs'=>[$item]]);
rejects(['enabled'=>true,'faqs'=>[]]);
rejects(['enabled'=>true,'faqs'=>['a'=>$item]]);
rejects(['enabled'=>true,'faqs'=>[$item],'tenant_id'=>5]);
rejects(['enabled'=>true,'faqs'=>[$item+['internal_notes'=>'private']]]);
rejects(['enabled'=>true,'faqs'=>[['question'=>'  ','answer'=>'yes']]]);
rejects(['enabled'=>true,'faqs'=>[['question'=>str_repeat('a',181),'answer'=>'yes']]]);
rejects(['enabled'=>true,'faqs'=>[['question'=>'q','answer'=>str_repeat('a',1001)]]]);
rejects(['enabled'=>true,'faqs'=>[$item,['question'=>'WHAT  COURSES ARE AVAILABLE?','answer'=>'different']]]);
rejects(['enabled'=>true,'faqs'=>array_fill(0,21,$item)]);
echo "Admissions assistant service checks passed.\n";
