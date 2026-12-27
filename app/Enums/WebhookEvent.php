<?php

namespace App\Enums;

enum WebhookEvent: string
{
    case DocumentStatusChanged = 'document.status_changed';
    case AgentRunFinished = 'agent_run.finished';
    case AgentRunAwaitingApproval = 'agent_run.awaiting_approval';
    case UsageReportReady = 'usage_report.ready';
}
