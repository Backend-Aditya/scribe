import { Head, usePoll } from '@inertiajs/react';
import type { Approval } from '@/components/approval-card';
import { ApprovalCard } from '@/components/approval-card';
import { AskPanel } from '@/components/ask-panel';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';

type ModelUsage = {
    operation: string;
    provider: string;
    model: string;
    calls: number;
    failed_calls: number;
    input_tokens: number;
    output_tokens: number;
    cost_usd: number;
    average_latency_ms: number;
};

type Usage = {
    month: string;
    token_budget: number | null;
    tokens: number;
    cost_usd: number;
    unpriced_calls: number;
    requests: number;
    models: ModelUsage[];
};

const dollars = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    maximumFractionDigits: 4,
});

export default function Dashboard({
    approvals,
    usage,
}: {
    approvals: Approval[];
    usage: Usage;
}) {
    usePoll(10_000, { only: ['approvals', 'usage'] });

    return (
        <>
            <Head title="Dashboard" />
            <h1 className="sr-only">Dashboard</h1>

            <div className="flex flex-col gap-4 p-4">
                <AskPanel />

                <Card>
                    <CardHeader>
                        <CardTitle>Waiting for your approval</CardTitle>
                        <CardDescription>
                            Nothing below happens until you approve it.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {approvals.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No open requests.
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-3">
                                {approvals.map((approval) => (
                                    <ApprovalCard
                                        key={approval.id}
                                        approval={approval}
                                    />
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Usage in {usage.month}</CardTitle>
                        <CardDescription>
                            {usage.tokens.toLocaleString()}
                            {usage.token_budget !== null &&
                                ` of ${usage.token_budget.toLocaleString()}`}{' '}
                            tokens, {usage.requests.toLocaleString()} requests,{' '}
                            {dollars.format(usage.cost_usd)}
                            {usage.unpriced_calls > 0 &&
                                `, plus ${usage.unpriced_calls} calls to models without a configured price`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4 overflow-x-auto">
                        {usage.token_budget !== null && (
                            <progress
                                aria-label="Share of the monthly token budget used"
                                value={usage.tokens}
                                max={usage.token_budget}
                                className="h-2 w-full overflow-hidden rounded-sm bg-muted [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-muted [&::-webkit-progress-value]:bg-primary"
                            />
                        )}
                        {usage.models.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No model calls yet this month.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-left text-muted-foreground">
                                    <tr>
                                        <th className="py-2 pr-4 font-normal">
                                            Model
                                        </th>
                                        <th className="py-2 pr-4 text-right font-normal">
                                            Calls
                                        </th>
                                        <th className="py-2 pr-4 text-right font-normal">
                                            Failed
                                        </th>
                                        <th className="py-2 pr-4 text-right font-normal">
                                            Tokens
                                        </th>
                                        <th className="py-2 pr-4 text-right font-normal">
                                            Latency
                                        </th>
                                        <th className="py-2 text-right font-normal">
                                            Cost
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {usage.models.map((row) => (
                                        <tr
                                            key={`${row.operation}-${row.provider}-${row.model}`}
                                            className="border-t"
                                        >
                                            <td className="py-2 pr-4">
                                                {row.model}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {row.calls.toLocaleString()}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {row.failed_calls.toLocaleString()}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {(
                                                    row.input_tokens +
                                                    row.output_tokens
                                                ).toLocaleString()}
                                            </td>
                                            <td className="py-2 pr-4 text-right">
                                                {row.average_latency_ms.toLocaleString()}{' '}
                                                ms
                                            </td>
                                            <td className="py-2 text-right">
                                                {dollars.format(row.cost_usd)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
