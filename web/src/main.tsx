import React from 'react';
import ReactDOM from 'react-dom/client';
import './index.css';
import './i18n';
import App from './App';

async function start() {
  // `vite build --mode demo` (GitHub Pages): answer the API inside the browser.
  if (import.meta.env.MODE === 'demo') {
    const { installDemo } = await import('./demo/demo');
    installDemo();
  }
  ReactDOM.createRoot(document.getElementById('root')!).render(
    <React.StrictMode>
      <App />
    </React.StrictMode>,
  );
}
start();
