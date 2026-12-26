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

/** Copy text to the clipboard. Resolves to whether that worked. */
export async function copyText(text: string): Promise<boolean> {
    try {
        if (window.isSecureContext && navigator.clipboard) {
            await navigator.clipboard.writeText(text);
        } else if (!copyBySelecting(text)) {
            throw new Error('Copying is not supported');
        }

        return true;
    } catch (error) {
        console.warn('Copy failed', error);

        return false;
    }
}
