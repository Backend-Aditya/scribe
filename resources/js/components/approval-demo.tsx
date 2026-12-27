import { useState } from 'react';
import { Button } from '@/components/ui/button';

/**
 * A sample of the approval step. Nothing here reaches the server.
 */
export function ApprovalDemo() {
    const [decision, setDecision] = useState<'approved' | 'rejected' | null>(
        null,
    );

    return (
        <div className="flex flex-col gap-5 rounded-lg border bg-card p-6 text-card-foreground sm:p-8">
            <p className="text-sm text-muted-foreground">
                An agent wants to save this note
            </p>
            <div className="flex flex-col gap-1 font-serif text-lg leading-relaxed">
                <p className="font-medium">Office move</p>
                <p>The Lisbon office moves to Rua Augusta in May 2027.</p>
            </div>
            <div className="flex min-h-9 flex-wrap items-center gap-3">
                {decision === null ? (
                    <>
                        <Button onClick={() => setDecision('approved')}>
                            Approve
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setDecision('rejected')}
                        >
                            Reject
                        </Button>
                    </>
                ) : (
                    <>
                        <p role="status">
                            {decision === 'approved'
                                ? 'Approved. The note is saved, and answers can now cite it.'
                                : 'Rejected. Nothing was saved.'}
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setDecision(null)}
                        >
                            Start over
                        </Button>
                    </>
                )}
            </div>
        </div>
    );
}
