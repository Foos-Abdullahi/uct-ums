import { Head, Link } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { logout } from '@/routes';

interface Props {
    balance: number;
}

export default function StudentFeesLocked({ balance }: Props) {
    const amount = Number(balance).toLocaleString(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });

    return (
        <>
            <Head title="Account Locked" />
            <div className="flex min-h-svh flex-col items-center justify-center bg-sidebar p-6">
                <div className="mb-8 text-white">
                    <AppLogo />
                </div>
                <Card className="w-full max-w-md border-destructive/30">
                    <CardHeader className="space-y-3 text-center">
                        <div className="mx-auto flex size-12 items-center justify-center rounded-full bg-destructive/10">
                            <AlertTriangle className="size-6 text-destructive" />
                        </div>
                        <CardTitle className="text-xl">
                            Access restricted — fees outstanding
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4 text-center text-sm text-muted-foreground">
                        <p>
                            You must pay{' '}
                            <span className="text-lg font-bold text-destructive">
                                ${amount}
                            </span>{' '}
                            to unlock your student portal.
                        </p>
                        <p>
                            Until your balance is cleared you can only view your
                            finance details.
                        </p>
                        <Button asChild className="w-full sm:w-auto">
                            <Link href="/student/fees">
                                View finance details
                            </Link>
                        </Button>
                        <div>
                            <Button variant="ghost" asChild className="text-xs">
                                <Link href={logout()} as="button">
                                    Log out
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
