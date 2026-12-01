import { createContext, useContext } from 'react';
import type { Bootstrap } from './types';

export interface SessionCtx {
  boot: Bootstrap;
  reload: () => Promise<void>;
}

export const Session = createContext<SessionCtx | null>(null);

export function useSession(): SessionCtx {
  const s = useContext(Session);
  if (!s) throw new Error('Session context missing');
  return s;
}
