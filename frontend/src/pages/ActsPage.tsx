import { useEffect, useState } from 'react';
import { apiGet, apiPost } from '../api/client';
import {
    createAct,
    getActs,
    getAvailableAdditionalWorks,
    type CreateActAdditionalWork,
} from '../api/acts';
import type {
    Act,
    ActStatus,
    AvailableAdditionalWork,
} from '../types/act';
import type { EstimateLine } from '../types/estimate';

type ActTab = 'create' | 'existing';

function formatMoney(value: string): string {
    return Number(value).toFixed(2);
}

interface ActsPageProps {
    projectId: number;
}

function ActsPage({ projectId }: ActsPageProps) {
    const [acts, setActs] = useState<Act[]>([]);
    const [lines, setLines] = useState<EstimateLine[]>([]);
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const [activeTab, setActiveTab] = useState<ActTab>('existing');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [actionError, setActionError] = useState<string | null>(null);
    const [processingId, setProcessingId] = useState<number | null>(null);
    const [creating, setCreating] = useState(false);
    const [additionalWorks, setAdditionalWorks] = useState<AvailableAdditionalWork[]>([]);
    const [selectedAdditionalWorkIds, setSelectedAdditionalWorkIds] = useState<number[]>([]);
    const [additionalWorkPrices, setAdditionalWorkPrices] = useState<Record<number, string>>({});

    async function loadData() {
        const [actsData, linesData, additionalWorksData] = await Promise.all([
            getActs(projectId),
            apiGet<EstimateLine[]>(`/estimates/${projectId}/availability`),
            getAvailableAdditionalWorks(projectId),
        ]);

        setActs(actsData);
        setLines(linesData);
        setAdditionalWorks(additionalWorksData);
    }

    useEffect(() => {
        loadData()
            .catch((err: Error) => setError(err.message))
            .finally(() => setLoading(false));
    }, [projectId]);

    async function handleCreateAct() {
        const items = lines
            .filter((line) => Number(quantities[line.estimate_line_id]) > 0)
            .map((line) => ({
                estimate_line_id: line.estimate_line_id,
                qty: quantities[line.estimate_line_id],
            }));

        const additionalWorks: CreateActAdditionalWork[] =
            selectedAdditionalWorkIds.map((id) => ({
                id,
                unit_price: additionalWorkPrices[id] ?? '',
            }));

        const hasInvalidPrice = additionalWorks.some(
            (work) =>
                !/^\d{1,10}(?:\.\d{1,2})?$/.test(work.unit_price)
                || Number(work.unit_price) <= 0,
        );

        if (hasInvalidPrice) {
            setActionError(
                'Enter a valid positive unit price for every selected additional work.',
            );
            return;
        }

        if (items.length === 0 && selectedAdditionalWorkIds.length === 0) {
            setActionError('Select at least one work item.');
            return;
        }

        setCreating(true);
        setActionError(null);

        try {
            await createAct(projectId, items, additionalWorks);
            setQuantities({});
            setSelectedAdditionalWorkIds([]);
            setAdditionalWorkPrices({});
            await loadData();
            setActiveTab('existing');
        } catch (err) {
            setActionError(
                err instanceof Error ? err.message : 'Failed to create act.',
            );
        } finally {
            setCreating(false);
        }
    }

    async function changeStatus(
        act: Act,
        action: 'send' | 'approve' | 'cancel',
    ) {
        if (action === 'cancel') {
            const confirmed = window.confirm(
                `Are you sure you want to cancel Act #${act.number}?`,
            );

            if (!confirmed) return;
        }

        setProcessingId(act.id);
        setActionError(null);

        try {
            await apiPost(`/acts/${act.id}/${action}`);

            const nextStatus: Record<typeof action, ActStatus> = {
                send: 'sent',
                approve: 'approved',
                cancel: 'cancelled',
            };

            setActs((current) =>
                current.map((item) =>
                    item.id === act.id
                        ? { ...item, status: nextStatus[action] }
                        : item,
                ),
            );

            if (action === 'cancel') {
                await loadData();
            }
        } catch (err) {
            setActionError(
                err instanceof Error ? err.message : 'Failed to update act status.',
            );
        } finally {
            setProcessingId(null);
        }
    }

    if (loading) return <p>Loading acts...</p>;
    if (error) return <p>Error: {error}</p>;

    const hasAvailableLines = lines.some(
        (line) => Number(line.available_qty) > 0,
    );
    const hasAvailableAdditionalWorks = additionalWorks.length > 0;

    return (
        <main className="container">
            <header className="page-header">
                <h1>Acts</h1>
                <p>Work completion acts for Estimate #{projectId}.</p>
            </header>

            <nav className="acts-tabs">
                <button
                    className={`acts-tab ${activeTab === 'existing' ? 'active' : ''}`}
                    onClick={() => {
                        setActiveTab('existing');
                        setActionError(null);
                    }}
                >
                    Existing Acts ({acts.length})
                </button>

                <button
                    className={`acts-tab ${activeTab === 'create' ? 'active' : ''}`}
                    onClick={() => {
                        setActiveTab('create');
                        setActionError(null);
                    }}
                >
                    Create Act
                </button>
            </nav>

            {actionError && <p className="action-error">{actionError}</p>}

            {activeTab === 'create' && (
                <section className="create-act-section">
                    <h2>Create a new act</h2>
                    <p>Select available work quantities to include in the act.</p>

                    {!hasAvailableLines && !hasAvailableAdditionalWorks && (
                        <p className="empty-availability">
                            No confirmed quantities are currently available for a new act.
                        </p>
                    )}

                    {hasAvailableLines && (
                        <div className="table-wrapper">
                            <table>
                                <thead>
                                <tr>
                                    <th>Work description</th>
                                    <th>Available</th>
                                    <th>Unit</th>
                                    <th>Quantity for act</th>
                                </tr>
                                </thead>
                                <tbody>
                                {lines.map((line) => {
                                    const available = Number(line.available_qty);

                                    return (
                                        <tr key={line.estimate_line_id}>
                                            <td>{line.description}</td>
                                            <td>{line.available_qty}</td>
                                            <td>{line.unit}</td>
                                            <td>
                                                <input
                                                    className="act-quantity-input"
                                                    type="number"
                                                    min="0"
                                                    max={line.available_qty}
                                                    step="0.001"
                                                    disabled={available <= 0}
                                                    value={quantities[line.estimate_line_id] ?? ''}
                                                    onChange={(event) =>
                                                        setQuantities((current) => ({
                                                            ...current,
                                                            [line.estimate_line_id]: event.target.value,
                                                        }))
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    );
                                })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {hasAvailableAdditionalWorks && (
                        <div className="additional-works-section">
                            <h3>Additional works</h3>
                            <p>These works are not included in the estimate and will be listed separately.</p>

                            <div className="table-wrapper">
                                <table>
                                    <thead>
                                    <tr>
                                        <th>Select</th>
                                        <th>Description</th>
                                        <th>Quantity</th>
                                        <th>Unit</th>
                                        <th>Unit price (UAH)</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    {additionalWorks.map((work) => (
                                        <tr key={work.id}>
                                            <td>
                                                <input
                                                    type="checkbox"
                                                    checked={selectedAdditionalWorkIds.includes(work.id)}
                                                    onChange={(event) =>
                                                        setSelectedAdditionalWorkIds((current) =>
                                                            event.target.checked
                                                                ? [...current, work.id]
                                                                : current.filter((id) => id !== work.id),
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td>{work.description}</td>
                                            <td>{work.qty}</td>
                                            <td>{work.unit}</td>
                                            <td>
                                                <input
                                                    className="act-quantity-input"
                                                    type="number"
                                                    min="0.01"
                                                    step="0.01"
                                                    placeholder="0.00"
                                                    value={additionalWorkPrices[work.id] ?? ''}
                                                    onChange={(event) =>
                                                        setAdditionalWorkPrices((current) => ({
                                                            ...current,
                                                            [work.id]: event.target.value,
                                                        }))
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {(hasAvailableLines || hasAvailableAdditionalWorks) && (
                        <div className="create-act-actions">
                            <button
                                className="confirm-button"
                                disabled={creating}
                                onClick={handleCreateAct}
                            >
                                {creating ? 'Creating...' : 'Create Act'}
                            </button>
                        </div>
                    )}
                </section>
            )}

            {activeTab === 'existing' && (
                <section className="acts-list-section">
                    <h2>Existing Acts</h2>

                    {acts.length === 0 ? (
                        <p>No acts have been created yet.</p>
                    ) : (
                        <div className="acts-list">
                            {acts.map((act) => (
                                <article className="act-card" key={act.id}>
                                    <div className="act-header">
                                        <div>
                                            <h3>Act #{act.number}</h3>
                                            <span className={`badge ${act.status}`}>
                                                {act.status}
                                            </span>
                                        </div>

                                        <strong className="act-total">
                                            {formatMoney(act.total)}
                                        </strong>
                                    </div>

                                    <div className="act-meta">
                                        <span>
                                            Created: {new Date(act.created_at).toLocaleDateString()}
                                        </span>
                                        <span>VAT: {formatMoney(act.vat_amount)}</span>
                                        <span>Lines: {act.lines.length}</span>
                                    </div>

                                    <div className="act-lines">
                                        {act.lines.map((line) => (
                                            <div className="act-line" key={line.id}>
                                                <span>{line.description}</span>
                                                <span>{line.qty} {line.unit}</span>
                                                <strong>{formatMoney(line.line_total)}</strong>
                                            </div>
                                        ))}
                                    </div>

                                    {act.additional_works.length > 0 && (
                                        <div className="act-lines additional-works">
                                            <h4>Additional works</h4>

                                            {act.additional_works.map((work) => (
                                                <div className="act-line" key={work.id}>
                                                    <span>{work.description}</span>
                                                    <span>{work.qty} {work.unit}</span>
                                                    <span>{formatMoney(work.unit_price)} UAH / unit</span>
                                                    <strong>{formatMoney(work.line_total)} UAH</strong>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    <div className="act-actions">
                                        {act.status === 'draft' && (
                                            <button
                                                className="confirm-button"
                                                disabled={processingId === act.id}
                                                onClick={() => changeStatus(act, 'send')}
                                            >
                                                {processingId === act.id ? 'Processing...' : 'Send'}
                                            </button>
                                        )}

                                        {act.status === 'sent' && (
                                            <button
                                                className="confirm-button"
                                                disabled={processingId === act.id}
                                                onClick={() => changeStatus(act, 'approve')}
                                            >
                                                {processingId === act.id ? 'Processing...' : 'Approve'}
                                            </button>
                                        )}

                                        {(act.status === 'draft' || act.status === 'sent') && (
                                            <button
                                                className="reject-button"
                                                disabled={processingId === act.id}
                                                onClick={() => changeStatus(act, 'cancel')}
                                            >
                                                Cancel
                                            </button>
                                        )}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            )}
        </main>
    );
}

export default ActsPage;
