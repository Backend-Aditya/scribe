import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/tool-approvals';

export type Approval = {
    id: string;
    tool: string;
    arguments: Record<string, unknown>;
    reason: string | null;
    requested_at: string | null;
};

export function ApprovalCard({ approval }: { approval: Approval }) {
    return (
        <li className="flex flex-col gap-3 rounded-lg border p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="font-mono text-sm font-medium">
                    {approval.tool}
                </span>
                <span className="text-xs text-muted-foreground">
                    {approval.requested_at}
                </span>
            </div>

            {approval.reason && (
                <p className="text-sm text-muted-foreground">
                    {approval.reason}
                </p>
            )}

            <dl className="flex flex-col gap-2 text-sm">
                {Object.entries(approval.arguments).map(([name, value]) => (
                    <div key={name}>
                        <dt className="text-xs text-muted-foreground">
                            {name}
                        </dt>
                        {/* Shown as plain text: a model wrote it, so it is never rendered as markup. */}
                        <dd className="max-h-64 overflow-y-auto font-serif text-base break-words whitespace-pre-wrap">
                            {typeof value === 'string'
                                ? value
                                : JSON.stringify(value)}
                        </dd>
                    </div>
                ))}
            </dl>

            <Form
                {...update.form(approval.id)}
                options={{ preserveScroll: true }}
                className="flex flex-wrap gap-2"
            >
                {({ processing }) => (
                    <>
                        <Input
                            name="note"
                            aria-label="Note for the requester"
                            placeholder="Note (optional)"
                            maxLength={500}
                            className="min-w-48 flex-1"
                        />
                        <Button
                            type="submit"
                            name="approved"
                            value="1"
                            disabled={processing}
                        >
                            Approve
                        </Button>
                        <Button
                            type="submit"
                            name="approved"
                            value="0"
                            variant="outline"
                            disabled={processing}
                        >
                            Reject
                        </Button>
                    </>
                )}
            </Form>
        </li>
    );
}
