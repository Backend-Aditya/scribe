import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index, store } from '@/routes/documents';

type DocumentRow = {
    id: string;
    title: string;
    source: string;
    searchable: boolean;
    version: number | null;
    status: string | null;
    error: string | null;
};

type Page = {
    data: DocumentRow[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

const SETTLED = ['ready', 'failed', 'superseded'];

export default function Documents({ documents }: { documents: Page }) {
    const { start, stop } = usePoll(
        1500,
        { only: ['documents'] },
        { autoStart: false },
    );
    const indexing = documents.data.some(
        (document) => !SETTLED.includes(document.status ?? ''),
    );

    useEffect(() => {
        if (indexing) {
            start();
        }

        return stop;
        // The poll functions are recreated on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [indexing]);

    return (
        <>
            <Head title="Documents" />
            <h1 className="sr-only">Documents</h1>

            <div className="flex flex-col gap-4 p-4">
                <Card>
                    <CardHeader>
                        <CardTitle>Add a document</CardTitle>
                        <CardDescription>
                            PDF, HTML, Markdown or plain text, up to 20 MB.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-6 md:grid-cols-2">
                        <Form
                            {...store.form()}
                            resetOnSuccess
                            className="flex flex-col gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Label htmlFor="file">Upload a file</Label>
                                    <div className="flex gap-2">
                                        <Input
                                            id="file"
                                            name="file"
                                            type="file"
                                            accept=".pdf,.html,.htm,.md,.markdown,.txt"
                                            required
                                        />
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Upload
                                        </Button>
                                    </div>
                                    <InputError message={errors.file} />
                                </>
                            )}
                        </Form>

                        <Form
                            {...store.form()}
                            resetOnSuccess
                            className="flex flex-col gap-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Label htmlFor="url">Import a URL</Label>
                                    <div className="flex gap-2">
                                        <Input
                                            id="url"
                                            name="url"
                                            type="url"
                                            placeholder="https://example.com/handbook"
                                            required
                                        />
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Import
                                        </Button>
                                    </div>
                                    <InputError message={errors.url} />
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {documents.data.length === 0 ? (
                    <p className="p-6 text-center text-sm text-muted-foreground">
                        No documents yet. Add one above to start asking
                        questions.
                    </p>
                ) : (
                    <ul className="flex flex-col divide-y rounded-xl border">
                        {documents.data.map((document) => (
                            <li
                                key={document.id}
                                className="flex items-center justify-between gap-4 p-4"
                            >
                                <div className="flex min-w-0 flex-col gap-1">
                                    <span className="truncate font-medium">
                                        {document.title}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        Version {document.version}, from{' '}
                                        {document.source}
                                        {document.searchable &&
                                            document.status !== 'ready' &&
                                            '. The previous version is still searchable'}
                                    </span>
                                    {document.error && (
                                        <span className="text-sm text-destructive">
                                            {document.error}
                                        </span>
                                    )}
                                </div>
                                <div className="flex shrink-0 items-center gap-3">
                                    <Badge
                                        variant={
                                            document.status === 'failed'
                                                ? 'destructive'
                                                : 'secondary'
                                        }
                                    >
                                        {document.status}
                                    </Badge>
                                    <Form
                                        {...destroy.form(document.id)}
                                        options={{ preserveScroll: true }}
                                        onBefore={() =>
                                            window.confirm(
                                                `Delete "${document.title}"? This cannot be undone.`,
                                            )
                                        }
                                    >
                                        <Button
                                            type="submit"
                                            variant="ghost"
                                            size="sm"
                                            aria-label={`Delete ${document.title}`}
                                        >
                                            Delete
                                        </Button>
                                    </Form>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <div className="flex justify-end gap-2">
                    {documents.prev_page_url && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={documents.prev_page_url}>Previous</Link>
                        </Button>
                    )}
                    {documents.next_page_url && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={documents.next_page_url}>Next</Link>
                        </Button>
                    )}
                </div>
            </div>
        </>
    );
}

Documents.layout = {
    breadcrumbs: [
        {
            title: 'Documents',
            href: index(),
        },
    ],
};
