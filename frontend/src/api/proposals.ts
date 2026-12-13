import { apiGet } from './client';
import type { Proposal } from '../types/proposal';

export function getProposals(estimateId: number): Promise<Proposal[]> {
    return apiGet<Proposal[]>(`/estimates/${estimateId}/proposals`);
}
