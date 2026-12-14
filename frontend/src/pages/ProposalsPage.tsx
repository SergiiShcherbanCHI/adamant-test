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
    const [selectedLines, setSelectedLines] = useState<Record<number, string>>({});
    const [additionalDescriptions, setAdditionalDescriptions] = useState<Record<number, string>>({});
    const [additionalUnits, setAdditionalUnits] = useState<Record<number, string>>({});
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

                const initialDescriptions: Record<number, string> = {};
                const initialUnits: Record<number, string> = {};

                items.forEach((item) => {
                    if (item.work_type === 'additional') {
                        initialDescriptions[item.id] = item.raw_text;
                        initialUnits[item.id] = '';
                    }
                });

                setAdditionalDescriptions(initialDescriptions);
                setAdditionalUnits(initialUnits);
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

    async function handleConfirmAdditional(proposal: Proposal) {
        const description = additionalDescriptions[proposal.id]?.trim();
        const unit = additionalUnits[proposal.id]?.trim();
        const qty = quantities[proposal.id]?.trim();

        if (!description) {
            setActionError('Enter a description for the additional work.');
            return;
        }

        if (!unit) {
            setActionError('Enter a unit for the additional work.');
            return;
        }

        if (!qty || !/^\d{1,9}(\.\d{1,3})?$/.test(qty) || Number(qty) <= 0) {
            setActionError('Enter a valid quantity greater than zero (up to 3 decimal places).');
            return;
        }

        setProcessingId(proposal.id);
        setActionError(null);

        try {
            await apiPost(`/proposals/${proposal.id}/confirm-additional`, {
                description,
                unit,
                qty,
            });

            setProposals((current) =>
                current.map((item) =>
                    item.id === proposal.id
                        ? {...item, status: 'confirmed'}
                        : item,
                ),
            );
        } catch (err) {
            setActionError(
                err instanceof Error ? err.message : 'Failed to confirm additional work.',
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

    async function handleResolve(proposal: Proposal) {
        const estimateLineId = selectedLines[proposal.id];
        const qty = quantities[proposal.id]?.trim();

        if (!estimateLineId) {
            setActionError('Please select an estimate line.');
            return;
        }

        if (!qty || !/^\d+(\.\d{1,3})?$/.test(qty) || Number(qty) <= 0) {
            setActionError('Enter a valid quantity greater than zero (up to 3 decimal places).');
            return;
        }

        setProcessingId(proposal.id);
        setActionError(null);

        try {
            await apiPost(`/proposals/${proposal.id}/resolve`, {
                estimate_line_id: Number(estimateLineId),
                qty,
            });

            const updatedProposals = await getProposals(projectId);

            setProposals(updatedProposals);

            const updatedAvailability = await apiGet<EstimateLine[]>(
                `/estimates/${projectId}/availability`,
            );

            setAvailability(updatedAvailability);
        } catch (err) {
            setActionError(
                err instanceof Error ? err.message : 'Failed to resolve proposal.',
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
                        const canResolve =
                            proposal.status === 'needs_info' &&
                            proposal.work_type === 'unclassified';
                        const canConfirmAdditional =
                            canReview && proposal.work_type === 'additional';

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
                                    {canResolve && (
                                        <label>
                                            Match with estimate line:
                                            <select
                                                className="proposal-select"
                                                value={selectedLines[proposal.id] ?? ''}
                                                disabled={processingId === proposal.id}
                                                onChange={(event) =>
                                                    setSelectedLines((current) => ({
                                                        ...current,
                                                        [proposal.id]: event.target.value,
                                                    }))
                                                }
                                            >
                                                <option value="">Select estimate line</option>

                                                {availability.map((line) => (
                                                    <option
                                                        key={line.estimate_line_id}
                                                        value={line.estimate_line_id}
                                                    >
                                                        {line.description} ({line.unit})
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}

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

                                    {canConfirmAdditional && (
                                        <>
                                            <label className="additional-description-field">
                                                Description:
                                                <input
                                                    type="text"
                                                    maxLength={255}
                                                    value={additionalDescriptions[proposal.id] ?? ''}
                                                    disabled={processingId === proposal.id}
                                                    onChange={(event) =>
                                                        setAdditionalDescriptions((current) => ({
                                                            ...current,
                                                            [proposal.id]: event.target.value,
                                                        }))
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Unit:
                                                <input
                                                    type="text"
                                                    maxLength={32}
                                                    placeholder="шт, м"
                                                    value={additionalUnits[proposal.id] ?? ''}
                                                    disabled={processingId === proposal.id}
                                                    onChange={(event) =>
                                                        setAdditionalUnits((current) => ({
                                                            ...current,
                                                            [proposal.id]: event.target.value,
                                                        }))
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Quantity:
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
                                        </>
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
                                        <strong>Source messages</strong>
                                        <span className="source-message-ids">
                                          IDs: {proposal.source_message_ids.join(', ')}
                                        </span>
                                    </div>

                                    {proposal.source_messages.length > 0 ? (
                                        proposal.source_messages.map((message, index) => (
                                            <div
                                                className="source-message-item"
                                                key={`${message.external_id}-${index}`}
                                            >
                                                <div className="source-message-meta">
                                                    <span>
                                                        <strong>ID:</strong> {message.external_id}
                                                    </span>
                                                    <span>
                                                        <strong>Author:</strong>{' '}
                                                            {message.sender_name ?? 'Unknown sender'}
                                                        </span>
                                                    {message.sent_at && (
                                                        <span>
                                                    <strong>Date:</strong>{' '}
                                                         {new Date(message.sent_at).toLocaleString()}
                                                    </span>
                                                    )}
                                                </div>
                                                <p>{message.content}</p>
                                            </div>
                                        ))
                                    ) : (
                                        <p>{proposal.chat_message?.content ?? proposal.raw_text}</p>
                                    )}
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

                                        {canResolve && (
                                            <button
                                                className="confirm-button"
                                                disabled={processingId === proposal.id}
                                                onClick={() => handleResolve(proposal)}
                                            >
                                                {processingId === proposal.id ? 'Processing...' : 'Resolve'}
                                            </button>
                                        )}

                                        {canConfirmAdditional && (
                                            <button
                                                className="confirm-button"
                                                disabled={processingId === proposal.id}
                                                onClick={() => handleConfirmAdditional(proposal)}
                                            >
                                                {processingId === proposal.id
                                                    ? 'Processing...'
                                                    : 'Confirm additional work'}
                                            </button>
                                        )}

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
