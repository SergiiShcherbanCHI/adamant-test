import { useEffect, useState } from 'react';
import { apiGet } from './api/client';
import { updateEstimateLinePrice } from './api/estimate';
import type { EstimateLine } from './types/estimate';
import DashboardPage from './pages/DashboardPage';
import ProposalsPage from './pages/ProposalsPage';
import ActsPage from './pages/ActsPage';

type Page = 'dashboard' | 'estimate' | 'proposals' | 'acts';

function App() {
  const [page, setPage] = useState<Page>('dashboard');
  const [projectId, setProjectId] = useState<number | null>(null);
  const [projectName, setProjectName] = useState<string>('');
  const [lines, setLines] = useState<EstimateLine[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [editingPriceId, setEditingPriceId] = useState<number | null>(null);
  const [priceDraft, setPriceDraft] = useState('');
  const [savingPrice, setSavingPrice] = useState(false);
  const [priceError, setPriceError] = useState<string | null>(null);

  useEffect(() => {
    if (page !== 'estimate' || projectId === null) {
      return;
    }

    setLoading(true);
    setError(null);

    apiGet<EstimateLine[]>(`/estimates/${projectId}/availability`)
        .then(setLines)
        .catch((err: Error) => setError(err.message))
        .finally(() => setLoading(false));
  }, [page, projectId]);

  const openProject = (id: number, name: string) => {
    setProjectId(id);
    setProjectName(name);
    setPage('estimate');
  };

  const backToDashboard = () => {
    setPage('dashboard');
  };

  const handleSavePrice = async () => {
    if (editingPriceId === null) {
      return;
    }

    if (!/^\d{1,10}(?:\.\d{1,2})?$/.test(priceDraft) || Number(priceDraft) <= 0) {
      setPriceError('Enter a valid positive price with up to 2 decimal places.');
      return;
    }

    setSavingPrice(true);
    setPriceError(null);

    try {
      const updated = await updateEstimateLinePrice(editingPriceId, priceDraft);

      setLines((current) =>
          current.map((line) =>
              line.estimate_line_id === updated.estimate_line_id
                  ? { ...line, unit_price: updated.unit_price }
                  : line,
          ),
      );

      setEditingPriceId(null);
      setPriceDraft('');
    } catch (error) {
      setPriceError(
          error instanceof Error ? error.message : 'Failed to update price.',
      );
    } finally {
      setSavingPrice(false);
    }
  };

  return (
      <>
        <nav className="navigation">
          <div className="navigation-inner">
            <strong>ADAMANT</strong>

            <div className="navigation-links">
              <button
                  className={page === 'dashboard' ? 'active' : ''}
                  onClick={backToDashboard}
              >
                Dashboard
              </button>
            </div>
          </div>
        </nav>

        {page === 'dashboard' && (
            <DashboardPage onOpenProject={openProject} />
        )}

        {page !== 'dashboard' && projectId !== null && (
            <main className="container">
              <header className="project-header">
                <div>
                  <span className="project-header-label">CURRENT PROJECT</span>
                  <h1>{projectName}</h1>
                  <p>Project #{projectId}</p>
                </div>
              </header>

              <div className="project-navigation">
                <button
                    className="btn btn-secondary"
                    onClick={backToDashboard}
                >
                  ← Back to Dashboard
                </button>

                <div className="project-tabs">
                  <button
                      className={page === 'estimate' ? 'active' : ''}
                      onClick={() => setPage('estimate')}
                  >
                    Estimate
                  </button>

                  <button
                      className={page === 'proposals' ? 'active' : ''}
                      onClick={() => setPage('proposals')}
                  >
                    AI Proposals
                  </button>

                  <button
                      className={page === 'acts' ? 'active' : ''}
                      onClick={() => setPage('acts')}
                  >
                    Acts
                  </button>
                </div>
              </div>

              {page === 'estimate' && (
                  <>
                    <header className="page-header">
                      <h2>Estimate</h2>
                    </header>

                    {loading && <p>Loading estimate...</p>}
                    {error && <p>Error: {error}</p>}

                    {!loading && !error && (
                        <section className="table-wrapper">
                          <table>
                            <thead>
                            <tr>
                              <th>Work description</th>
                              <th>Unit</th>
                              <th>Unit price</th>
                              <th>Planned</th>
                              <th>Confirmed</th>
                              <th>Reserved</th>
                              <th>Available</th>
                              <th>Over plan</th>
                            </tr>
                            </thead>

                            <tbody>
                            {lines.map((line) => (
                                <tr key={line.estimate_line_id}>
                                  <td>{line.description}</td>
                                  <td>{line.unit}</td>

                                  <td>
                                    {editingPriceId === line.estimate_line_id ? (
                                        <div className="price-editor">
                                          <input
                                              className="price-input"
                                              type="number"
                                              min="0.01"
                                              step="0.01"
                                              value={priceDraft}
                                              onChange={(event) =>
                                                  setPriceDraft(event.target.value)
                                              }
                                          />

                                          <div className="price-actions">
                                            <button
                                                className="btn btn-primary"
                                                onClick={handleSavePrice}
                                                disabled={savingPrice}
                                            >
                                              {savingPrice ? 'Saving...' : 'Save'}
                                            </button>

                                            <button
                                                className="btn btn-secondary"
                                                onClick={() => {
                                                  setEditingPriceId(null);
                                                  setPriceDraft('');
                                                  setPriceError(null);
                                                }}
                                                disabled={savingPrice}
                                            >
                                              Cancel
                                            </button>
                                          </div>
                                        </div>
                                    ) : (
                                        <div className="price-display">
                                          <span>{line.unit_price} UAH</span>

                                          <button
                                              className="btn btn-secondary"
                                              onClick={() => {
                                                setEditingPriceId(line.estimate_line_id);
                                                setPriceDraft(line.unit_price);
                                                setPriceError(null);
                                              }}
                                          >
                                            Edit
                                          </button>
                                        </div>
                                    )}
                                  </td>

                                  <td>{line.planned_qty}</td>
                                  <td>{line.confirmed_qty}</td>
                                  <td>{line.reserved_qty}</td>

                                  <td className="available">
                                    {line.available_qty}
                                  </td>

                                  <td
                                      className={
                                        Number(line.over_plan_qty) > 0
                                            ? 'warning'
                                            : ''
                                      }
                                  >
                                    {line.over_plan_qty}
                                  </td>
                                </tr>
                            ))}
                            </tbody>
                          </table>

                          {priceError && (
                              <p className="price-error">{priceError}</p>
                          )}
                        </section>
                    )}
                  </>
              )}

              {page === 'proposals' && (
                  <ProposalsPage projectId={projectId} />
              )}

              {page === 'acts' && (
                  <ActsPage projectId={projectId} />
              )}
            </main>
        )}
      </>
  );
}

export default App;
