<?php
namespace App\Commands;
use App\Services\PushDispatcher;
use CodeIgniter\CLI\{BaseCommand,CLI};
final class DispatchPushReminders extends BaseCommand
{
    protected $group='Notifications';protected $name='push:dispatch';protected $description='Dispatch opted-in class, assignment and revision reminders and inspect provider receipts.';
    protected $options=['--dry-run'=>'Count due reminders without writes or provider requests.'];
    public function run(array $params){$dry=CLI::getOption('dry-run')!==null;$result=PushDispatcher::dispatch($dry);if(!$dry)$result['receipts_checked']=PushDispatcher::receipts();CLI::write(json_encode($result,JSON_THROW_ON_ERROR));return EXIT_SUCCESS;}
}
