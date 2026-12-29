import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** The look of a link in text, for links that can't be a TextLink. */
export const TEXT_LINK_CLASSES =
    'text-foreground underline decoration-separator underline-offset-4 transition-[color,text-decoration-color] duration-300 ease-out hover:decoration-current!';

type Props = ComponentProps<typeof Link>;

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link className={cn(TEXT_LINK_CLASSES, className)} {...props}>
            {children}
        </Link>
    );
}
