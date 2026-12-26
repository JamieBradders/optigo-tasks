import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { copyInviteLink } from '@/lib/copy-invite-link';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            const { type, message, inviteLink } = data;

            toast[type](
                message,
                inviteLink === undefined
                    ? undefined
                    : {
                          action: {
                              label: 'Copy invite link',
                              onClick: () => void copyInviteLink(inviteLink),
                          },
                          // There is something to do here, so it stays until it is used or closed.
                          duration: Infinity,
                          closeButton: true,
                      },
            );
        });
    }, []);
}
