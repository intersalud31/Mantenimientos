<?php
namespace App\Console\Commands;

use App\Security\Sgi\RoleAdministration;
use Illuminate\Console\Command;

final class BootstrapSgiAdministrator extends Command
{
    protected $signature='sgi:bootstrap-admin {user : Existing active identity ID} {--database= : Exact database name} {--reason= : Audit reason}';
    protected $description='One-time, explicitly confirmed SGI administrator bootstrap (trusted console only)';
    public function handle(RoleAdministration $roles): int
    {
        if (!ctype_digit((string)$this->argument('user')) || !$this->option('database') || !$this->option('reason')) {
            $this->error('Explicit user, --database and --reason are required.'); return self::FAILURE;
        }
        if (!$this->input->isInteractive() || !$this->confirm('Authorize initial SGI administrator '.$this->argument('user').' on '.$this->option('database').'?',false)) return self::FAILURE;
        $roles->bootstrap((int)$this->argument('user'),$this->option('database'),$this->option('reason'));
        $this->info('SGI bootstrap completed and audited.'); return self::SUCCESS;
    }
}
