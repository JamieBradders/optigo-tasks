import type { ComponentProps } from 'react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

/**
 * A person's initials in a circle. Size it, and its text, through className.
 */
export function UserAvatar({
    name,
    className,
    ...props
}: { name: string } & ComponentProps<typeof Avatar>) {
    const getInitials = useInitials();

    return (
        <Avatar className={cn('size-8 text-xs', className)} {...props}>
            <AvatarFallback className="font-medium">
                {getInitials(name)}
            </AvatarFallback>
        </Avatar>
    );
}
