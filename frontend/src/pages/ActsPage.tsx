
import { useEffect, useState } from 'react';
import { apiGet, apiPost } from '../api/client';
import { createAct, getActs } from '../api/acts';
import type { Act, ActStatus } from '../types/act';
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

    async function loadData() {
        const [actsData, linesData] = await Promise.all([
            getActs(projectId),
            apiGet<EstimateLine[]>(`/estimates/${projectId}/availability`),
        ]);

        setActs(actsData);
        setLines(linesData);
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

        if (items.length === 0) {
            setActionError('Select at least one work item.');
            return;
        }

        setCreating(true);
        setActionError(null);

        try {
            await createAct(projectId, items);
            setQuantities({});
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

                    {!hasAvailableLines ? (
                        <p className="empty-availability">
                            No confirmed quantities are currently available for a new act.
                        </p>
                    ) : (
                        <>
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

                            <div className="create-act-actions">
                                <button
                                    className="confirm-button"
                                    disabled={creating}
                                    onClick={handleCreateAct}
                                >
                                    {creating ? 'Creating...' : 'Create Act'}
                                </button>
                            </div>
                        </>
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
