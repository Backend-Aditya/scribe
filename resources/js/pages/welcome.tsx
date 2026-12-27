import { Head, Link, usePage } from '@inertiajs/react';
import { AnswerDemo } from '@/components/answer-demo';
import AppLogoIcon from '@/components/app-logo-icon';
import { ApprovalDemo } from '@/components/approval-demo';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const request = `curl $SCRIBE_URL/api/v1/answers \\
  -H "Authorization: Bearer $TOKEN" \\
  -H "Content-Type: application/json" \\
  -d '{"question": "How long do refunds take?"}'`;

const controls = [
    {
        name: 'Budgets',
        detail: 'Each organization can have a monthly token limit. Model calls stop when it is used up.',
    },
    {
        name: 'Access',
        detail: 'Each API client gets only the permissions you select, and you can revoke it.',
    },
    {
        name: 'Personal data',
        detail: 'Emails, phone numbers and card numbers are removed before text goes to a model.',
    },
    {
        name: 'New versions',
        detail: 'The old version stays searchable until the new one is ready.',
    },
];

export default function Welcome() {
    const { auth, name } = usePage().props;

    return (
        <>
            <Head title="Answers you can check" />
            <div className="min-h-screen bg-background text-foreground">
                <div className="bg-desk text-white">
                    <header className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-5 sm:px-8">
                        <span className="flex items-center gap-2.5 text-xl font-semibold tracking-tight">
                            <AppLogoIcon
                                aria-hidden="true"
                                className="size-8 fill-current"
                            />
                            {name}
                        </span>
                        {!auth.user && (
                            <Link
                                href={login()}
                                className="rounded-sm font-medium underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-marker-1"
                            >
                                Log in
                            </Link>
                        )}
                    </header>

                    <main className="mx-auto grid max-w-7xl gap-12 px-5 pt-10 pb-16 sm:px-8 lg:grid-cols-[5fr_6fr] lg:gap-16 lg:pt-16 lg:pb-24">
                        <div className="flex flex-col items-start gap-6">
                            <h1 className="text-5xl leading-none font-bold tracking-tight text-balance sm:text-6xl xl:text-7xl">
                                Answers you can check
                            </h1>
                            <p className="max-w-md text-lg leading-relaxed text-white/85">
                                Upload your documents and ask a question. {name}{' '}
                                answers from them alone and marks the passage
                                behind every statement.
                            </p>
                            <Button
                                asChild
                                size="lg"
                                className="bg-marker-1 text-base text-ink hover:bg-marker-1/85 focus-visible:ring-white"
                            >
                                {auth.user ? (
                                    <Link href={dashboard()}>
                                        Open dashboard
                                    </Link>
                                ) : (
                                    <Link href={register()}>
                                        Create account
                                    </Link>
                                )}
                            </Button>
                        </div>
                        <AnswerDemo />
                    </main>
                </div>

                <section className="mx-auto grid max-w-7xl items-center gap-10 px-5 py-16 sm:px-8 lg:grid-cols-[6fr_5fr] lg:gap-16 lg:py-24">
                    <div className="flex flex-col gap-4">
                        <h2 className="text-3xl font-bold tracking-tight text-balance sm:text-4xl">
                            Agents ask before they write
                        </h2>
                        <p className="max-w-prose text-lg leading-relaxed text-muted-foreground">
                            Connect an AI agent and it can search and read your
                            documents. When it wants to add something, the
                            request waits until a person in your team decides.
                        </p>
                    </div>
                    <ApprovalDemo />
                </section>

                <section className="border-t bg-card text-card-foreground">
                    <div className="mx-auto grid max-w-7xl gap-10 px-5 py-16 sm:px-8 lg:grid-cols-[5fr_6fr] lg:gap-16 lg:py-24">
                        <div className="flex flex-col gap-4">
                            <h2 className="text-3xl font-bold tracking-tight text-balance sm:text-4xl">
                                One knowledge base for your code too
                            </h2>
                            <p className="max-w-prose text-lg leading-relaxed text-muted-foreground">
                                Call the REST API from your product, or give an
                                MCP client the address{' '}
                                <code className="text-foreground">
                                    $SCRIBE_URL/mcp
                                </code>
                                . Both work from the same documents.
                            </p>
                        </div>
                        <pre
                            tabIndex={0}
                            aria-label="Example API request"
                            className="self-center overflow-x-auto rounded-lg bg-ink p-6 text-sm leading-relaxed text-white dark:bg-background"
                        >
                            <code>{request}</code>
                        </pre>
                        <dl className="grid gap-x-10 gap-y-8 border-t pt-10 sm:grid-cols-2 lg:col-span-2 lg:grid-cols-4">
                            {controls.map((control) => (
                                <div
                                    key={control.name}
                                    className="flex flex-col gap-1.5"
                                >
                                    <dt className="font-semibold">
                                        {control.name}
                                    </dt>
                                    <dd className="leading-relaxed text-muted-foreground">
                                        {control.detail}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>

                <footer className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-5 py-8 text-sm text-muted-foreground sm:px-8">
                    <span>{name}</span>
                    <a
                        href="https://github.com/Backend-Aditya/scribe"
                        className="rounded-sm underline underline-offset-4 hover:text-foreground"
                    >
                        Source code on GitHub
                    </a>
                </footer>
            </div>
        </>
    );
}
