import { Head, Link, usePage } from '@inertiajs/react';
import { dashboard, login } from '@/routes';
import { register } from '@/routes';
import { ReceiptText, Split, Users } from 'lucide-react';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Welcome to PayUp" />
            <div className="flex min-h-screen flex-col items-center bg-[#FDFDFC] p-6 text-[#1b1b18] lg:justify-center lg:p-8 dark:bg-[#0a0a0a]">
                <header className="mb-6 w-full max-w-[335px] text-sm not-has-[nav]:hidden lg:max-w-4xl">
                    <nav className="flex items-center justify-end gap-4">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                            >
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href={login()}
                                    className="inline-block rounded-sm border border-transparent px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                                >
                                    Log in
                                </Link>
                                <Link
                                    href={register()}
                                    className="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 text-sm leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                                >
                                    Register
                                </Link>
                            </>
                        )}
                    </nav>
                </header>
                <div className="flex w-full items-center justify-center opacity-100 transition-opacity duration-750 lg:grow starting:opacity-0">
                    <main className="flex w-full max-w-[335px] flex-col gap-8 lg:max-w-4xl lg:gap-12">
                        <div className="flex flex-col gap-4 text-center">
                            <h1 className="text-4xl font-bold lg:text-5xl">
                                Split bills
                                <br />
                                the easy way
                            </h1>
                            <p className="text-lg text-[#706f6c] dark:text-[#A1A09A]">
                                Create bills, scan receipts, split costs fairly,
                                and get paid. All in one place.
                            </p>
                        </div>

                        <div className="grid gap-6 lg:grid-cols-3">
                            <div className="rounded-lg bg-white p-6 shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] dark:bg-[#161615] dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d]">
                                <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-lg bg-[#F3BEC7] dark:bg-[#4B0600]">
                                    <ReceiptText className="h-6 w-6 text-[#1b1b18] dark:text-[#EDEDEC]" />
                                </div>
                                <h3 className="mb-2 font-semibold">
                                    Scan Receipts
                                </h3>
                                <p className="text-sm text-[#706f6c] dark:text-[#A1A09A]">
                                    Upload a photo and let our OCR automatically
                                    extract items and amounts
                                </p>
                            </div>

                            <div className="rounded-lg bg-white p-6 shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] dark:bg-[#161615] dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d]">
                                <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-lg bg-[#F8B803] dark:bg-[#391800]">
                                    <Split className="h-6 w-6 text-[#1b1b18] dark:text-[#EDEDEC]" />
                                </div>
                                <h3 className="mb-2 font-semibold">
                                    Smart Splits
                                </h3>
                                <p className="text-sm text-[#706f6c] dark:text-[#A1A09A]">
                                    Assign items to people and split costs
                                    exactly how you want
                                </p>
                            </div>

                            <div className="rounded-lg bg-white p-6 shadow-[inset_0px_0px_0px_1px_rgba(26,26,0,0.16)] dark:bg-[#161615] dark:shadow-[inset_0px_0px_0px_1px_#fffaed2d]">
                                <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-lg bg-[#D4F3F8] dark:bg-[#003D47]">
                                    <Users className="h-6 w-6 text-[#1b1b18] dark:text-[#EDEDEC]" />
                                </div>
                                <h3 className="mb-2 font-semibold">
                                    Collect Payments
                                </h3>
                                <p className="text-sm text-[#706f6c] dark:text-[#A1A09A]">
                                    Send payment requests and get paid directly
                                    through multiple payment methods
                                </p>
                            </div>
                        </div>

                        <div className="flex gap-3 text-sm leading-normal">
                            <Link
                                href={auth.user ? dashboard() : register()}
                                className="inline-block rounded-sm border border-black bg-[#1b1b18] px-5 py-2 text-sm leading-normal text-white hover:border-black hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:border-white dark:hover:bg-white"
                            >
                                {auth.user ? 'Go to Dashboard' : 'Get Started'}
                            </Link>
                            {!auth.user && (
                                <Link
                                    href={login()}
                                    className="inline-block rounded-sm border border-[#19140035] px-5 py-2 text-sm leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                                >
                                    Sign in
                                </Link>
                            )}
                        </div>
                    </main>
                </div>
                <div className="hidden h-14.5 lg:block"></div>
            </div>
        </>
    );
}
