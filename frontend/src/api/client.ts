const API_URL = import.meta.env.VITE_API_URL || '/api';

interface ApiResponse<T> {
    success: boolean;
    data: T;
    message?: string;
}

export async function apiGet<T>(endpoint: string): Promise<T> {
    const response = await fetch(`${API_URL}${endpoint}`);
    const result: ApiResponse<T> = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message || 'API request failed');
    }

    return result.data;
}

export async function apiPost<T>(
    endpoint: string,
    body?: unknown,
): Promise<T> {
    const response = await fetch(`${API_URL}${endpoint}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const result: ApiResponse<T> = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message || 'API request failed');
    }

    return result.data;
}

export async function apiPatch<T>(
    endpoint: string,
    body: unknown,
): Promise<T> {
    const response = await fetch(`${API_URL}${endpoint}`, {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(body),
    });

    const result: ApiResponse<T> = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message || 'API request failed');
    }

    return result.data;
}
