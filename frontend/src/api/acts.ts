import { apiGet, apiPost } from './client';
import type { Act } from '../types/act';

export function getActs(estimateId: number): Promise<Act[]> {
    return apiGet<Act[]>(`/estimates/${estimateId}/acts`);
}

export function getAct(actId: number): Promise<Act> {
    return apiGet<Act>(`/acts/${actId}`);
}

export interface CreateActItem {
    estimate_line_id: number;
    qty: string;
}

export function createAct(
    estimateId: number,
    items: CreateActItem[],
): Promise<Act> {
    return apiPost<Act>(`/estimates/${estimateId}/acts`, { items });
}
