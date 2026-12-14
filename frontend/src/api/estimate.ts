import { apiPatch } from './client';

export interface UpdatedEstimateLinePrice {
    estimate_line_id: number;
    unit_price: string;
}

export function updateEstimateLinePrice(
    lineId: number,
    unitPrice: string,
): Promise<UpdatedEstimateLinePrice> {
    return apiPatch<UpdatedEstimateLinePrice>(
        `/estimate-lines/${lineId}/price`,
        { unit_price: unitPrice },
    );
}