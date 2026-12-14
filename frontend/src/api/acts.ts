import { apiGet, apiPost } from './client';
import type { Act, AvailableAdditionalWork } from '../types/act';

export function getActs(estimateId: number): Promise<Act[]> {
    return apiGet<Act[]>(`/estimates/${estimateId}/acts`);
}

export function getAct(actId: number): Promise<Act> {
    return apiGet<Act>(`/acts/${actId}`);
}

export function getAvailableAdditionalWorks(
    estimateId: number,
): Promise<AvailableAdditionalWork[]> {
    return apiGet<AvailableAdditionalWork[]>(
        `/estimates/${estimateId}/acts/available-additional-works`,
    );
}

export interface CreateActItem {
    estimate_line_id: number;
    qty: string;
}

export interface CreateActAdditionalWork {
    id: number;
    unit_price: string;
}

export function createAct(
    estimateId: number,
    items: CreateActItem[],
    additionalWorks: CreateActAdditionalWork[] = [],
): Promise<Act> {
    return apiPost<Act>(`/estimates/${estimateId}/acts`, {
        items,
        additional_work_ids: additionalWorks,
    });
}
