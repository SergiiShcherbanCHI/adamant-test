export type ActStatus = 'draft' | 'sent' | 'approved' | 'cancelled';

export interface ActLine {
    id: number;
    estimate_line_id: number;
    description: string;
    unit: string;
    qty: string;
    unit_price: string;
    line_total: string;
}

export interface Act {
    id: number;
    number: number;
    status: ActStatus;
    period_from: string | null;
    period_to: string | null;
    subtotal: string;
    vat_rate: string;
    vat_amount: string;
    total: string;
    created_at: string;
    lines: ActLine[];
}
