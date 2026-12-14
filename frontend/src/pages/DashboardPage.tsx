
import { useEffect, useState } from 'react';
import {
    createProject,
    getProjects,
    type Project,
    type CreateProjectResponse,
} from '../api/projects';
import * as React from "react";

interface Props {
    onOpenProject: (projectId: number, projectName: string) => void;
}

function DashboardPage({ onOpenProject }: Props) {
    const [projects, setProjects] = useState<Project[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const [showForm, setShowForm] = useState(false);
    const [estimateFile, setEstimateFile] = useState<File | null>(null);
    const [messagesFile, setMessagesFile] = useState<File | null>(null);
    const [creating, setCreating] = useState(false);
    const [createError, setCreateError] = useState<string | null>(null);
    const [result, setResult] = useState<CreateProjectResponse | null>(null);

    const loadProjects = () => {
        setLoading(true);

        getProjects()
            .then(setProjects)
            .catch((err: Error) => setError(err.message))
            .finally(() => setLoading(false));
    };

    useEffect(() => {
        loadProjects();
    }, []);

    const handleCreateProject = async (
        event: React.FormEvent<HTMLFormElement>,
    ) => {
        event.preventDefault();

        if (!estimateFile || !messagesFile) {
            setCreateError('Please select both JSON files.');
            return;
        }

        setCreating(true);
        setCreateError(null);
        setResult(null);

        try {
            const response = await createProject(estimateFile, messagesFile);

            setResult(response);
            setEstimateFile(null);
            setMessagesFile(null);
            setShowForm(false);

            loadProjects();
        } catch (err) {
            setCreateError(
                err instanceof Error ? err.message : 'Something went wrong.',
            );
        } finally {
            setCreating(false);
        }
    };

    return (
        <main className="container">
            <header className="page-header">
                <div>
                    <h1>Dashboard</h1>
                    <p>Manage your construction projects.</p>
                </div>

                <button
                    className={`btn ${showForm ? 'btn-secondary' : 'btn-primary'}`}
                    onClick={() => setShowForm(!showForm)}
                >
                    {showForm ? 'Cancel' : 'Create New Project'}
                </button>
            </header>

            {showForm && (
                <section className="table-wrapper" style={{ padding: '24px', marginBottom: '32px' }}>
                    <h2>New Project</h2>
                    <p>Upload the estimate and team messages JSON files.</p>

                    <form className="project-form" onSubmit={handleCreateProject}>
                        <div className="project-form-field">
                            <label>
                                <strong>Estimate JSON</strong>
                                <input
                                    className="file-input"
                                    type="file"
                                    accept=".json,application/json"
                                    onChange={(event) =>
                                        setEstimateFile(event.target.files?.[0] ?? null)
                                    }
                                />
                            </label>
                        </div>

                        <div className="project-form-field">
                            <label>
                                <strong>Messages JSON</strong>
                                <input
                                    className="file-input"
                                    type="file"
                                    accept=".json,application/json"
                                    onChange={(event) =>
                                        setMessagesFile(event.target.files?.[0] ?? null)
                                    }
                                />
                            </label>
                        </div>

                        {createError && <p className="warning">{createError}</p>}

                        <button
                            className="btn btn-primary"
                            type="submit"
                            disabled={creating}
                        >
                            {creating ? 'Creating project...' : 'Create Project'}
                        </button>
                    </form>
                </section>
            )}

            {result && (
                <section className="table-wrapper" style={{ padding: '24px', marginBottom: '32px' }}>
                    <h2>Project created successfully</h2>
                    <p>
                        <strong>{result.estimate.name}</strong>
                        {' '} (Project #{result.estimate.id})
                    </p>
                    <p>
                        Messages imported: {result.messages.imported} / {result.messages.total}
                    </p>
                    <p>
                        AI extraction status: <strong>{result.extraction.status}</strong>
                    </p>

                    {result.extraction.error && (
                        <p className="warning">
                            Extraction failed: {result.extraction.error}
                        </p>
                    )}

                    <button
                        className="btn btn-primary"
                        onClick={() => onOpenProject(result.estimate.id, result.estimate.name)}
                    >
                        Open Project
                    </button>
                </section>
            )}

            <section>
                <h2>Projects</h2>

                {loading && <p>Loading projects...</p>}
                {error && <p>Error: {error}</p>}

                {!loading && !error && projects.length === 0 && (
                    <p>No projects yet.</p>
                )}

                {!loading && !error && projects.length > 0 && (
                    <div className="table-wrapper">
                        <table>
                            <thead>
                            <tr>
                                <th>Project</th>
                                <th>Created</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            {projects.map((project) => (
                                <tr key={project.id}>
                                    <td>
                                        <strong>{project.name}</strong>
                                        <div>Project #{project.id}</div>
                                    </td>
                                    <td>
                                        {new Date(project.created_at).toLocaleDateString()}
                                    </td>
                                    <td>
                                        <button
                                            className="btn btn-success"
                                            onClick={() => onOpenProject(project.id, project.name)}
                                        >
                                            Open project
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </main>
    );
}

export default DashboardPage;
