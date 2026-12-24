import { useFlashToast } from '@/hooks/use-flash-toast';
import { useAppearance } from '@/hooks/use-appearance';
import { useIsMobile } from '@/hooks/use-mobile';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

/** The distance from the bottom of a phone's screen that clears the buttons there, such as the board's "New task". */
const PHONE_OFFSET = { bottom: 88 };

function Toaster({ ...props }: ToasterProps) {
    const { appearance } = useAppearance();
    const isMobile = useIsMobile();

    useFlashToast();

    return (
        <Sonner
            theme={appearance}
            className="toaster group"
            position="bottom-right"
            // Sonner's own idea of a phone stops at 600px wide, so wider ones need the main offset too.
            offset={isMobile ? PHONE_OFFSET : undefined}
            mobileOffset={PHONE_OFFSET}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
