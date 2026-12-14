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

export interface ActAdditionalWork {
    id: number;
    work_confirmation_id: number;
    description: string;
    unit: string;
    qty: string;
    unit_price: string;
    line_total: string;
}

export interface AvailableAdditionalWork {
    id: number;
    description: string;
    unit: string;
    qty: string;
    confirmed_at: string;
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
    additional_works: ActAdditionalWork[];
}
