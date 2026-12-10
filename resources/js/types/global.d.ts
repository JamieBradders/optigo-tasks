import type { Auth } from '@/types/auth';
import type { ProjectSummary } from '@/types/project';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            projects: ProjectSummary[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
