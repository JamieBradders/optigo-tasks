import ProjectCategories from '@/components/project-categories';
import { ProjectSettingsTabs } from '@/components/project-settings-tabs';
import type {
    Category,
    CategoryColor,
    CategoryColorOption,
    ProjectSettingsCounts,
    ProjectSummary,
} from '@/types';

type ProjectCategoriesPageProps = {
    project: ProjectSummary;
    counts: ProjectSettingsCounts;
    categories: Category[];
    categoryColors: CategoryColorOption[];
    nextCategoryColor: CategoryColor;
};

export default function ProjectCategoriesPage({
    project,
    counts,
    categories,
    categoryColors,
    nextCategoryColor,
}: ProjectCategoriesPageProps) {
    return (
        <ProjectSettingsTabs
            project={project}
            counts={counts}
            current="Categories"
        >
            <ProjectCategories
                project={project}
                categories={categories}
                colors={categoryColors}
                nextColor={nextCategoryColor}
            />
        </ProjectSettingsTabs>
    );
}
