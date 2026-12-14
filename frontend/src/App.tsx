
import { useEffect, useState } from 'react';
import { apiGet } from './api/client';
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
                                  <td>{line.planned_qty}</td>
                                  <td>{line.confirmed_qty}</td>
                                  <td>{line.reserved_qty}</td>
                                  <td className="available">
                                    {line.available_qty}
                                  </td>
                                  <td className={Number(line.over_plan_qty) > 0 ? 'warning' : ''}>
                                    {line.over_plan_qty}
                                  </td>
                                </tr>
                            ))}
                            </tbody>
                          </table>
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
