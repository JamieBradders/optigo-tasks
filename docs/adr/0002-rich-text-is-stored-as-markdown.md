# Rich text is stored as Markdown

Task descriptions and Comments are edited with editorcn (Tiptap v3), but stored as Markdown text, not as the editor's default HTML or ProseMirror JSON. Markdown is readable in the database, portable to export, and independent of the editor, which matters for a future NativePHP client. Loading and saving go through the official `@tiptap/markdown` extension.

## Considered Options

- **HTML (editorcn's default)**: lossless for every editor feature, but ties stored content to editor markup and needs sanitising on every render.
- **ProseMirror JSON**: lossless and safe to render, but unreadable outside Tiptap and fragile across schema changes.

## Consequences

- The editor only offers formatting Markdown can represent. Colour, highlight, underline, alignment and (for now) tables are removed from the copied editorcn toolbars.
- Mentions are stored in editorcn's shortcode `[mention id="…" label="…"]`. This is our stored syntax, and later notification code can parse it on the server. Plain Markdown renderers will show it as literal text.
- `@tiptap/markdown` is labelled Beta, so round-trip snapshot tests guard the supported content.
- Every editor and the read-only renderer must share one extension set, because Tiptap shares Markdown tokenizers across editors on a page.
- Images are uploaded and referenced by URL, never embedded as base64 data URLs.
