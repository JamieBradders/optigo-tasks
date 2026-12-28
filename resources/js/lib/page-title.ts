const appName = import.meta.env.VITE_APP_NAME || 'OptiGo Tasks';

/** The browser's title for a page: its own title followed by the app's name, or only the app's name when it has no title. */
export function pageTitle(title: string): string {
    return title ? `${title} - ${appName}` : appName;
}
