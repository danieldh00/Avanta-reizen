<?php

namespace App\Domains\NodeTransfer;

use App\Domains\Audit\AuditLabels;
use Illuminate\Support\ServiceProvider;

/**
 * The one-time move of users and settings from the previous CRM (docs/adr/0011): the command and the audit label.
 */
class NodeTransferServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'node_transfer.imported' => 'Gebruikers en instellingen overgezet uit het oude CRM',
        ]));
        if ($this->app->runningInConsole()) {
            $this->commands([ImportNodeAccountsCommand::class]);
        }
    }
}
