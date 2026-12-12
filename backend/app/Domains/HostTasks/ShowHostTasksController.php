<?php

namespace App\Domains\HostTasks;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/beheer/servertaken: the fixed command for the Proxmox host and every server task with its state. Right
 * "systeem".
 */
class ShowHostTasksController
{
    public function __invoke(HostTaskList $tasks): JsonResponse
    {
        return response()->json($tasks->view());
    }
}
