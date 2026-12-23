import { StaticRenderer } from '@/components/static-renderer';
import { markdownToDocument, richTextExtensions } from '@/lib/rich-text';
import { cn } from '@/lib/utils';
import '@/components/extensions/mention/style.css';
import '@/components/static-renderer/style.css';
import '@/components/rich-text.css';

const extensions = richTextExtensions();

/** Stored Markdown rendered read-only with the static renderer and the shared extension set. */
export function RichTextContent({
    markdown,
    className,
}: {
    markdown: string;
    className?: string;
}) {
    return (
        <StaticRenderer
            content={markdownToDocument(markdown)}
            extensions={extensions}
            className={cn('text-sm/normal', className)}
        />
    );
}
