import { Form, Head, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { destroy, index, store } from '@/routes/clients';

type Client = { id: string; name: string; scopes: string[] | null };

export default function Clients({
    clients,
    scopes,
}: {
    clients: Client[];
    scopes: Record<string, string>;
}) {
    const created = usePage().flash.client as
        | { id: string; secret: string }
        | undefined;

    return (
        <>
            <Head title="API clients" />
            <h1 className="sr-only">API clients</h1>

            <div className="flex flex-col gap-4 p-4">
                {created && (
                    <Alert>
                        <AlertTitle>
                            Copy the secret now. It is not shown again.
                        </AlertTitle>
                        <AlertDescription className="font-mono break-all">
                            <span>Client id: {created.id}</span>
                            <span>Client secret: {created.secret}</span>
                        </AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>Create a client</CardTitle>
                        <CardDescription>
                            For your own servers. The client can do only what
                            you select here.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...store.form()}
                            resetOnSuccess
                            className="flex flex-col gap-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            maxLength={100}
                                            required
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <fieldset className="grid gap-2 md:grid-cols-2">
                                        <legend className="mb-2 text-sm font-medium">
                                            Scopes
                                        </legend>
                                        {Object.entries(scopes).map(
                                            ([scope, description]) => (
                                                <label
                                                    key={scope}
                                                    className="flex items-start gap-2 text-sm"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        name="scopes[]"
                                                        value={scope}
                                                        className="mt-1 accent-primary"
                                                    />
                                                    <span className="flex flex-col">
                                                        <span>
                                                            {description}
                                                        </span>
                                                        <span className="font-mono text-xs text-muted-foreground">
                                                            {scope}
                                                        </span>
                                                    </span>
                                                </label>
                                            ),
                                        )}
                                    </fieldset>
                                    <InputError message={errors.scopes} />
                                    <div>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Create client
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {clients.length > 0 && (
                    <ul className="flex flex-col divide-y rounded-xl border">
                        {clients.map((client) => (
                            <li
                                key={client.id}
                                className="flex items-center justify-between gap-4 p-4"
                            >
                                <div className="flex min-w-0 flex-col gap-2">
                                    <span className="font-medium">
                                        {client.name}
                                    </span>
                                    <span className="font-mono text-xs break-all text-muted-foreground">
                                        {client.id}
                                    </span>
                                    <span className="flex flex-wrap gap-1">
                                        {(client.scopes ?? []).map((scope) => (
                                            <Badge
                                                key={scope}
                                                variant="secondary"
                                            >
                                                {scope}
                                            </Badge>
                                        ))}
                                    </span>
                                </div>
                                <Form
                                    {...destroy.form(client.id)}
                                    options={{ preserveScroll: true }}
                                    onBefore={() =>
                                        window.confirm(
                                            `Revoke "${client.name}"? Its tokens stop working at once.`,
                                        )
                                    }
                                >
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                    >
                                        Revoke
                                    </Button>
                                </Form>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

Clients.layout = {
    breadcrumbs: [
        {
            title: 'API clients',
            href: index(),
        },
    ],
};
