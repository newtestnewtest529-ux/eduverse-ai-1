<?php
declare(strict_types=1);
namespace App\Services {
    class LearningCompanion {
        public static function setting(string $key,mixed $default=null): mixed {
            $value=getenv($key); return $value===false?$default:$value;
        }
    }
}
namespace {
    require __DIR__.'/../app/Services/CentralWorkforce.php';
    use App\Services\CentralWorkforce as W;
    function check(bool $ok): void {if (!$ok) throw new \RuntimeException('Assertion failed');}
    function denied(callable $work): void {
        try {$work();} catch (\DomainException) {return;} throw new \RuntimeException('Unexpected authorization');
    }
    putenv('EDUVERSE_AI_CREDENTIAL_KEY='.base64_encode(random_bytes(32)));
    $workspace=str_repeat('a',32);$install=str_repeat('b',32);
    $token='wf_'.str_repeat('x',43);
    $sealed=W::seal($token,1,$workspace,$install);
    check($sealed!==$token && W::open($sealed,1,$workspace,$install)===$token);
    check(W::seal($token,1,$workspace,$install)!==$sealed);
    denied(fn()=>W::open($sealed,2,$workspace,$install));
    denied(fn()=>W::open($sealed,1,str_repeat('c',32),$install));
    denied(fn()=>W::open($sealed,1,$workspace,str_repeat('c',32)));
    $tampered=base64_decode($sealed);$tampered[30]=chr(ord($tampered[30])^1);
    denied(fn()=>W::open(base64_encode($tampered),1,$workspace,$install));
    putenv('EDUVERSE_AI_CREDENTIAL_KEY='.base64_encode(random_bytes(32)));
    denied(fn()=>W::open($sealed,1,$workspace,$install));
    check(W::validToken('wf2_'.str_repeat('d',64)));
    check(!W::validToken('wfp_'.str_repeat('d',43)));
    putenv('EDUVERSE_WORKFORCE_ORIGIN=https://workforce.example.test/');
    check(W::assistedUrl($workspace,'active')==='https://workforce.example.test/?connect=1&workspace='.$workspace);
    check(W::assistedUrl($workspace,'paused')===null);
    check(W::assistedUrl('invalid','active')===null);
    putenv('EDUVERSE_WORKFORCE_ORIGIN=https://user:pass@workforce.example.test');
    check(W::assistedUrl($workspace,'active')===null);
    echo "Workforce credential contract passed.\n";
}
