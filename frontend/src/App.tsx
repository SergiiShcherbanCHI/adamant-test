import { useEffect, useState } from 'react';
import { apiGet } from './api/client';
import type { EstimateLine } from './types/estimate';
import ProposalsPage from './pages/ProposalsPage';
import ActsPage from './pages/ActsPage';

type Page = 'estimate' | 'proposals' | 'acts';

function App() {
  const [page, setPage] = useState<Page>('estimate');
  const [lines, setLines] = useState<EstimateLine[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    apiGet<EstimateLine[]>('/estimates/1/availability')
        .then(setLines)
        .catch((err: Error) => setError(err.message))
        .finally(() => setLoading(false));
  }, []);

  return (
      <>
        <nav className="navigation">
          <div className="navigation-inner">
            <strong>ADAMANT</strong>

            <div className="navigation-links">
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
        </nav>

        {page === 'proposals' ? (
            <ProposalsPage />
        ) : page === 'acts' ? (
            <ActsPage />
        ) : (
            <main className="container">
              <header className="page-header">
                <h1>Estimate #1</h1>
                <p>Office, 7 Vyhadana Street (180 m²)</p>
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
                            <td className="available">{line.available_qty}</td>
                            <td className={Number(line.over_plan_qty) > 0 ? 'warning' : ''}>
                              {line.over_plan_qty}
                            </td>
                          </tr>
                      ))}
                      </tbody>
                    </table>
                  </section>
              )}
            </main>
        )}
      </>
  );
}

export default App;
