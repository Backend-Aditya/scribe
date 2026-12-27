import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

export default function Welcome() {
    const { auth, name } = usePage().props;

    return (
        <>
            <Head title="Knowledge and agent API" />
            <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground">
                <h1 className="text-4xl font-semibold tracking-tight text-balance">
                    {name}
                </h1>
                <p className="max-w-prose text-balance text-muted-foreground">
                    Answers from your own documents, with the passage behind
                    every statement. For your team, your code and your agents.
                </p>
                <div className="flex gap-3">
                    {auth.user ? (
                        <Button asChild>
                            <Link href={dashboard()}>Open dashboard</Link>
                        </Button>
                    ) : (
                        <>
                            <Button asChild>
                                <Link href={register()}>Create account</Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={login()}>Log in</Link>
                            </Button>
                        </>
                    )}
                </div>
            </main>
        </>
    );
}
