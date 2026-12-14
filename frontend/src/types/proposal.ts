export interface SourceMessage {
    external_id: string;
    content: string;
    sender_name: string | null;
    sent_at: string | null;
}

export interface Proposal {
    id: number;
    work_type: 'estimate' | 'additional' | 'unclassified';
    status: 'pending' | 'needs_info' | 'confirmed' | 'rejected';
    proposed_qty: string | null;
    estimate_line: {
        id: number;
        description: string;
        unit: string;
    } | null;
    raw_text: string;
    question: string | null;
    source_message_ids: string[];
    chat_message: {
        external_id: number;
        content: string;
        sender_name: string;
        sent_at: string;
    } | null;
    extraction_run_id: number;
    source_messages: SourceMessage[];
}
