export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header
            className={
                variant === 'small' ? '' : 'mb-5 flex flex-col gap-0.5 sm:mb-6'
            }
        >
            <h2
                className={
                    variant === 'small'
                        ? 'mb-0.5 text-base font-extrabold'
                        : 'text-2xl font-extrabold tracking-tight'
                }
            >
                {title}
            </h2>
            {description && (
                <p className="text-muted-foreground text-sm">{description}</p>
            )}
        </header>
    );
}
