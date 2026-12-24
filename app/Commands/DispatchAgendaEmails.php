<?php

namespace App\Commands;

use App\Services\AgendaEmail;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class DispatchAgendaEmails extends BaseCommand
{
    protected $group = 'Agenda';
    protected $name = 'agenda:dispatch-email';
    protected $description = 'Send due agenda reminders to accounts that opted in.';

    public function run(array $params)
    {
        $sent = AgendaEmail::dispatch(db_connect());
        if ($sent) CLI::write('Sent ' . $sent . ' agenda reminder email(s).');
        return EXIT_SUCCESS;
    }
}
