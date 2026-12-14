
import { apiGet } from './client';

export interface Project {
    id: number;
    name: string;
    created_at: string;
}

export interface CreateProjectResponse {
    estimate: {
        id: number;
        name: string;
    };
    messages: {
        imported: number;
        skipped: number;
        total: number;
    };
    extraction: {
        id: number | null;
        status: string;
        error?: string;
    };
}

export function getProjects(): Promise<Project[]> {
    return apiGet<Project[]>('/projects');
}

export async function createProject(
    estimateFile: File,
    messagesFile: File,
): Promise<CreateProjectResponse> {
    const formData = new FormData();

    formData.append('estimate', estimateFile);
    formData.append('messages', messagesFile);

    const response = await fetch('/api/projects', {
        method: 'POST',
        body: formData,
    });

    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message || 'Failed to create project.');
    }

    return result.data;
}
