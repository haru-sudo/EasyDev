import { useCallback, useEffect, useState } from 'react';
import { get, put } from '../../lib/api';

export interface AdminSettings {
  settings: Record<string, string | boolean | null>;
  models: Record<string, string>;
  efforts: string[];
  urls: { base: string; webhook: string };
}

export function useSettings() {
  const [data, setData] = useState<AdminSettings | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => get<AdminSettings>('/api/admin/settings').then(setData).catch((e) => setError(e.message)), []);
  useEffect(() => {
    load();
  }, [load]);
  const save = async (patch: Record<string, unknown>) => {
    const r = await put<AdminSettings>('/api/admin/settings', patch);
    setData(r);
    return r;
  };
  return { data, error, save, reload: load };
}
