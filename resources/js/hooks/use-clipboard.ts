// Credit: https://usehooks-ts.com/
import { useState } from 'react';

export type CopiedValue = string | null;
export type CopyFn = (text: string) => Promise<boolean>;
export type UseClipboardReturn = [CopiedValue, CopyFn];

/**
 * Copy text by selecting it in an off-screen textarea. Browsers only offer the Clipboard API on HTTPS or localhost, and a self-hosted
 * install is often served over plain HTTP, so this older route keeps copying working there. An open menu or dialog takes back any focus
 * that leaves it, so the textarea goes inside the one in use.
 */
function copyBySelecting(text: string): boolean {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.top = '0';
    textarea.style.opacity = '0';
    const container =
        document.activeElement?.closest('[role="menu"], [role="dialog"]') ??
        document.body;
    container.appendChild(textarea);
    textarea.select();

    try {
        return document.execCommand('copy');
    } finally {
        textarea.remove();
    }
}

export function useClipboard(): UseClipboardReturn {
    const [copiedText, setCopiedText] = useState<CopiedValue>(null);

    const copy: CopyFn = async (text) => {
        try {
            if (window.isSecureContext && navigator.clipboard) {
                await navigator.clipboard.writeText(text);
            } else if (!copyBySelecting(text)) {
                throw new Error('Copying is not supported');
            }

            setCopiedText(text);

            return true;
        } catch (error) {
            console.warn('Copy failed', error);
            setCopiedText(null);

            return false;
        }
    };

    return [copiedText, copy];
}
