<?php

namespace App\Http\Resources;

use App\Application\DTOs\SyncStatusOutput;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SyncStatusOutput */
class SyncStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pending_jobs' => $this->pendingJobs,
            'failed_jobs' => $this->failedJobs,
            'last_job' => $this->lastJob,
            'account_statuses' => $this->accountStatuses,
            'reprocessable_jobs' => $this->reprocessableJobs,
        ];
    }
}
