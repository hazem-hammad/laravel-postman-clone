import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { App } from './app';
import { RunDetailView } from './components/runs/run-detail-view';
import { RunDiffView } from './components/runs/run-diff-view';
import { ChainEditorView } from './components/chains/chain-editor-view';
import { getRuntime } from './lib/runtime';
import './styles/index.css';

const root = document.getElementById('app');
if (!root) throw new Error('No #app element');

const basename = `/${getRuntime().route_prefix}`;

createRoot(root).render(
  <StrictMode>
    <BrowserRouter basename={basename}>
      <Routes>
        <Route path="/" element={<App />} />
        <Route
          path="/collections/:collectionId/requests/:requestId"
          element={<App />}
        />
        {/* v0.5.2 — permalink to a stored run, read-only. */}
        <Route path="/runs/:id" element={<RunDetailView />} />
        {/* v0.5.8 — side-by-side diff between two stored runs. */}
        <Route path="/runs/:a/diff/:b" element={<RunDiffView />} />
        {/* v0.6.2 — chain editor route. */}
        <Route path="/chains/:id" element={<ChainEditorView />} />
      </Routes>
    </BrowserRouter>
  </StrictMode>
);
