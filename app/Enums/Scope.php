<?php

namespace App\Enums;

/**
 * OAuth scopes a tenant can grant to a client. Every API route and every tool names exactly one.
 */
enum Scope: string
{
    case KnowledgeSearch = 'knowledge:search';
    case AnswersCreate = 'answers:create';
    case DocumentsRead = 'documents:read';
    case DocumentsWrite = 'documents:write';
    case NotesWrite = 'notes:write';
    case AgentsRun = 'agents:run';
    case UsageRead = 'usage:read';
    case WebhooksManage = 'webhooks:manage';

    public function description(): string
    {
        return match ($this) {
            self::KnowledgeSearch => 'Search your knowledge base',
            self::AnswersCreate => 'Ask questions and receive cited answers',
            self::DocumentsRead => 'Read your documents',
            self::DocumentsWrite => 'Upload, re-index and delete documents',
            self::NotesWrite => 'Propose new notes (each one needs your approval)',
            self::AgentsRun => 'Run the knowledge agent',
            self::UsageRead => 'View usage and cost',
            self::WebhooksManage => 'Manage webhook endpoints',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        return array_column(array_map(
            fn (self $scope): array => [$scope->value, $scope->description()],
            self::cases(),
        ), 1, 0);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
