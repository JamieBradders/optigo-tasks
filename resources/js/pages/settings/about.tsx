import { Head } from "@inertiajs/react";
import type { ComponentProps } from "react";
import { SettingRow } from "@/components/settings-parts";
import { TEXT_LINK_CLASSES } from "@/components/text-link";
import { cn } from "@/lib/utils";
import { edit } from "@/routes/profile";

const REPOSITORY_URL = "https://github.com/JamieBradders/optigo-tasks";

function ExternalLink({ className, ...props }: ComponentProps<"a">) {
    return (
        <a
            target="_blank"
            rel="noopener noreferrer"
            className={cn(TEXT_LINK_CLASSES, className)}
            {...props}
        />
    );
}

export default function About({ version }: { version: string }) {
    return (
        <>
            <Head title="About" />

            <SettingRow label={<h2 className="font-medium">Version</h2>}>
                <p data-test="version">{version}</p>
            </SettingRow>

            <SettingRow
                label={<h2 className="font-medium">About OptiGo Tasks</h2>}
            >
                <div className="space-y-3">
                    <p>
                        OptiGo Tasks is a lightweight, self-hosted project
                        manager for one person or a small team. Create a
                        Project, add Tasks, and move them across a board from
                        Backlog to Done.
                    </p>
                    <p>
                        Found a bug? Check the{" "}
                        <ExternalLink href={`${REPOSITORY_URL}/issues`}>
                            existing issues on GitHub
                        </ExternalLink>{" "}
                        first. If yours isn't there, open a new one and include
                        the version above.
                    </p>
                </div>
            </SettingRow>

            <SettingRow label={<h2 className="font-medium">Source code</h2>}>
                <ExternalLink
                    href={REPOSITORY_URL}
                    className="max-md:inline-flex max-md:h-11 max-md:items-center"
                >
                    OptiGo Tasks on GitHub
                </ExternalLink>
            </SettingRow>
        </>
    );
}

About.layout = {
    breadcrumbs: [
        {
            title: "Account settings",
            href: edit(),
        },
    ],
};
