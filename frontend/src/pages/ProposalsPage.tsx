import {useEffect, useState} from 'react';
import {apiGet, apiPost} from '../api/client';
import {getProposals} from '../api/proposals';
import type {Proposal} from '../types/proposal';
import type {EstimateLine} from '../types/estimate';

interface ProposalsPageProps {
    projectId: number;
}

function ProposalsPage({projectId}: ProposalsPageProps) {
    const [proposals, setProposals] = useState<Proposal[]>([]);
    const [availability, setAvailability] = useState<EstimateLine[]>([]);
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const [processingId, setProcessingId] = useState<number | null>(null);

    useEffect(() => {
        Promise.all([
            getProposals(projectId),
            apiGet<EstimateLine[]>(`/estimates/${projectId}/availability`),
        ])
            .then(([items, lines]) => {
                setProposals(items);
                setAvailability(lines);

                const initialQuantities: Record<number, string> = {};

                items.forEach((item) => {
                    initialQuantities[item.id] = item.proposed_qty ?? '';
                });

                setQuantities(initialQuantities);
            })
            .catch((err: Error) => setError(err.message))
            .finally(() => setLoading(false));
    }, [projectId]);

    async function handleConfirm(proposal: Proposal) {
        const qty = quantities[proposal.id]?.trim();

        if (!qty || !/^\d+(\.\d{1,3})?$/.test(qty) || Number(qty) <= 0) {
            setActionError('Enter a valid quantity greater than zero (up to 3 decimal places).');
            return;
        }

        setProcessingId(proposal.id);
        setActionError(null);

        try {
            await apiPost(`/proposals/${proposal.id}/confirm`, {qty});

            setProposals((current) =>
                current.map((item) =>
                    item.id === proposal.id
                        ? {...item, status: 'confirmed'}
                        : item,
                ),
            );

            const updatedAvailability = await apiGet<EstimateLine[]>(
                `/estimates/${projectId}/availability`,
            );
            setAvailability(updatedAvailability);
        } catch (err) {
            setActionError(
                err instanceof Error ? err.message : 'Failed to confirm proposal.',
            );
        } finally {
            setProcessingId(null);
        }
    }

    async function handleReject(proposal: Proposal) {
        const confirmed = window.confirm(
            `Are you sure you want to reject proposal #${proposal.id}?`,
        );

        if (!confirmed) return;

        setProcessingId(proposal.id);
        setActionError(null);

        try {
            await apiPost(`/proposals/${proposal.id}/reject`);

            setProposals((current) =>
                current.map((item) =>
                    item.id === proposal.id
                        ? {...item, status: 'rejected'}
                        : item,
                ),
            );
        } catch (err) {
            setActionError(
                err instanceof Error ? err.message : 'Failed to reject proposal.',
            );
        } finally {
            setProcessingId(null);
        }
    }

    if (loading) return <p>Loading proposals...</p>;
    if (error) return <p>Error: {error}</p>;

    return (
        <main className="container">
            <header className="page-header">
                <h1>AI Proposals</h1>
                <p>Review work items extracted from project messages.</p>
            </header>

            {actionError && <p className="action-error">{actionError}</p>}

            {proposals.length === 0 ? (
                <p>No proposals found.</p>
            ) : (
                <section className="proposals-list">
                    {proposals.map((proposal) => {
                        const canReview = ['pending', 'needs_info'].includes(proposal.status);
                        const canConfirm = canReview && proposal.work_type === 'estimate';

                        const estimateAvailability = availability.find(
                            (line) => line.estimate_line_id === proposal.estimate_line?.id,
                        );

                        const overPlanQty = Number(
                            estimateAvailability?.over_plan_qty ?? 0,
                        );

                        return (
                            <article className="proposal-card" key={proposal.id}>
                                <div className="proposal-header">
                                    <div>
                                        <span className={`badge ${proposal.status}`}>
                                            {proposal.status.replace('_', ' ')}
                                        </span>
                                        <span className="work-type">{proposal.work_type}</span>
                                    </div>
                                    <strong>#{proposal.id}</strong>
                                </div>

                                <h3>
                                    {proposal.estimate_line?.description ?? proposal.raw_text}
                                </h3>

                                {overPlanQty > 0 && (
                                    <div className="proposal-over-plan">
                                        <strong>Over estimate plan</strong>
                                        <p>
                                            Confirmed quantity exceeds the planned quantity
                                            by {overPlanQty} {estimateAvailability?.unit}.
                                        </p>
                                    </div>
                                )}

                                <div className="proposal-details">
                                    {canConfirm && (
                                        <label>
                                            Quantity to confirm:
                                            <input
                                                type="number"
                                                min="0.001"
                                                step="0.001"
                                                value={quantities[proposal.id] ?? ''}
                                                disabled={processingId === proposal.id}
                                                onChange={(event) =>
                                                    setQuantities((current) => ({
                                                        ...current,
                                                        [proposal.id]: event.target.value,
                                                    }))
                                                }
                                            />
                                        </label>
                                    )}

                                    {proposal.proposed_qty && !canConfirm && (
                                        <span>
                                            Proposed quantity: {proposal.proposed_qty}
                                        </span>
                                    )}

                                    {proposal.estimate_line && (
                                        <span>Unit: {proposal.estimate_line.unit}</span>
                                    )}
                                </div>

                                {proposal.question && (
                                    <div className="proposal-question">
                                        <strong>AI question</strong>
                                        <p>{proposal.question}</p>
                                    </div>
                                )}

                                <div className="source-message">
                                    <div className="source-message-header">
                                        <strong>Source message</strong>
                                        <span className="source-message-ids">
                                          IDs: {proposal.source_message_ids.join(', ')}
                                        </span>
                                    </div>

                                    {proposal.chat_message && (
                                        <div className="source-message-meta">
                                          <span>
                                            <strong>Author:</strong>{' '}
                                              {proposal.chat_message.sender_name ?? 'Unknown sender'}
                                          </span>

                                            {proposal.chat_message.sent_at && (
                                                <span>
                                                    <strong>Date:</strong>{' '}
                                                    {new Date(proposal.chat_message.sent_at).toLocaleString()}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                    <p>
                                        {proposal.chat_message?.content ?? proposal.raw_text}
                                    </p>
                                </div>

                                {canReview && (
                                    <div className="proposal-actions">
                                        <button
                                            className="reject-button"
                                            disabled={processingId === proposal.id}
                                            onClick={() => handleReject(proposal)}
                                        >
                                            Reject
                                        </button>

                                        {canConfirm && (
                                            <button
                                                className="confirm-button"
                                                disabled={processingId === proposal.id}
                                                onClick={() => handleConfirm(proposal)}
                                            >
                                                {processingId === proposal.id
                                                    ? 'Processing...'
                                                    : 'Confirm'}
                                            </button>
                                        )}
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </section>
            )}
        </main>
    );
}

export default ProposalsPage;
