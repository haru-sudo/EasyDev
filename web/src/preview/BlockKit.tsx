/* A small Block Kit renderer for the simulated Slack preview. Unknown blocks are shown as JSON. */
import type { ReactNode } from 'react';

type Obj = Record<string, any>;

export function mrkdwn(text: string): ReactNode {
  // Very small subset: *bold*, _italic_, ~strike~, `code`, <url|label>, <@U123>, newlines.
  const parts: ReactNode[] = [];
  const re = /(\*[^*\n]+\*|_[^_\n]+_|~[^~\n]+~|`[^`\n]+`|<[^>\n]+>)/g;
  let last = 0;
  let m: RegExpExecArray | null;
  let key = 0;
  while ((m = re.exec(text))) {
    if (m.index > last) parts.push(text.slice(last, m.index));
    const tok = m[0];
    if (tok[0] === '*') parts.push(<b key={key++}>{tok.slice(1, -1)}</b>);
    else if (tok[0] === '_') parts.push(<i key={key++}>{tok.slice(1, -1)}</i>);
    else if (tok[0] === '~') parts.push(<s key={key++}>{tok.slice(1, -1)}</s>);
    else if (tok[0] === '`') parts.push(<code key={key++} className="rounded-sm bg-slate-100 px-1 text-[0.85em] text-red-700 dark:bg-slate-800">{tok.slice(1, -1)}</code>);
    else {
      const inner = tok.slice(1, -1);
      if (inner.startsWith('@')) parts.push(<span key={key++} className="rounded-sm bg-sky-100 px-1 text-sky-800">@{inner.slice(1)}</span>);
      else if (inner.startsWith('#')) parts.push(<span key={key++} className="text-sky-700">#{inner.split('|')[1] ?? inner.slice(1)}</span>);
      else if (inner.startsWith('!')) parts.push(<b key={key++}>@{inner.slice(1).split('|')[0]}</b>);
      else {
        const [href, label] = inner.split('|');
        parts.push(<a key={key++} className="text-sky-700 underline" href={href} target="_blank" rel="noreferrer">{label ?? href}</a>);
      }
    }
    last = m.index + tok.length;
  }
  if (last < text.length) parts.push(text.slice(last));
  return <span className="whitespace-pre-wrap">{parts}</span>;
}

const txt = (t: Obj | undefined) => (!t ? null : t.type === 'mrkdwn' ? mrkdwn(String(t.text ?? '')) : <span className="whitespace-pre-wrap">{String(t.text ?? '')}</span>);

export interface BlockActions {
  onAction: (a: { action_id: string; block_id?: string; value?: string; text?: string; type: string; selected_option?: Obj }) => void;
  values?: Record<string, Record<string, Obj>>;
  setValue?: (blockId: string, actionId: string, v: Obj) => void;
}

function Element({ el, blockId, ctx }: { el: Obj; blockId?: string; ctx: BlockActions }) {
  if (el.type === 'button') {
    const style = el.style === 'primary' ? 'bg-emerald-700 text-white border-emerald-700' : el.style === 'danger' ? 'border-red-600 text-red-700' : 'border-slate-300';
    return (
      <button className={`rounded-sm border px-3 py-1 text-sm font-medium ${style}`} onClick={() => ctx.onAction({ type: 'button', action_id: el.action_id, block_id: blockId, value: el.value, text: el.text?.text })}>
        {el.text?.text}
      </button>
    );
  }
  if (el.type === 'static_select' || el.type === 'external_select') {
    return (
      <select
        className="rounded-sm border border-slate-300 px-2 py-1 text-sm dark:bg-slate-800"
        defaultValue=""
        onChange={(e) => {
          const opt = (el.options ?? []).find((o: Obj) => o.value === e.target.value);
          if (ctx.setValue && blockId) ctx.setValue(blockId, el.action_id, { type: el.type, selected_option: opt });
          else ctx.onAction({ type: el.type, action_id: el.action_id, block_id: blockId, selected_option: opt });
        }}
      >
        <option value="" disabled>{el.placeholder?.text ?? '—'}</option>
        {(el.options ?? []).map((o: Obj) => <option key={o.value} value={o.value}>{o.text?.text}</option>)}
      </select>
    );
  }
  if (el.type === 'plain_text_input') {
    const Tag = el.multiline ? 'textarea' : 'input';
    return (
      <Tag
        className="w-full rounded-sm border border-slate-300 px-2 py-1 text-sm dark:bg-slate-800"
        placeholder={el.placeholder?.text}
        defaultValue={el.initial_value}
        onChange={(e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => blockId && ctx.setValue?.(blockId, el.action_id, { type: 'plain_text_input', value: e.target.value })}
      />
    );
  }
  if (el.type === 'image') return <img src={el.image_url} alt={el.alt_text} className="h-12 w-12 rounded-sm object-cover" />;
  if (el.type === 'mrkdwn' || el.type === 'plain_text') return <span className="text-xs text-slate-500">{txt(el)}</span>;
  if (el.type === 'datepicker') return <input type="date" className="rounded-sm border border-slate-300 px-2 py-1 text-sm" defaultValue={el.initial_date} onChange={(e) => blockId && ctx.setValue?.(blockId, el.action_id, { type: 'datepicker', selected_date: e.target.value })} />;
  return <code className="text-[10px] text-slate-400">[{el.type}]</code>;
}

export function Blocks({ blocks, ctx }: { blocks: Obj[]; ctx: BlockActions }) {
  return (
    <div className="space-y-2">
      {blocks.map((b, i) => {
        switch (b.type) {
          case 'section':
            return (
              <div key={i} className="flex gap-3">
                <div className="flex-1 space-y-1 text-sm">
                  {b.text && <div>{txt(b.text)}</div>}
                  {b.fields && <div className="grid grid-cols-2 gap-2">{b.fields.map((f: Obj, j: number) => <div key={j}>{txt(f)}</div>)}</div>}
                </div>
                {b.accessory && <Element el={b.accessory} blockId={b.block_id} ctx={ctx} />}
              </div>
            );
          case 'header':
            return <div key={i} className="text-base font-bold">{b.text?.text}</div>;
          case 'divider':
            return <hr key={i} className="border-slate-200 dark:border-slate-700" />;
          case 'context':
            return <div key={i} className="flex flex-wrap items-center gap-2">{(b.elements ?? []).map((el: Obj, j: number) => <Element key={j} el={el} blockId={b.block_id} ctx={ctx} />)}</div>;
          case 'actions':
            return <div key={i} className="flex flex-wrap gap-2">{(b.elements ?? []).map((el: Obj, j: number) => <Element key={j} el={el} blockId={b.block_id} ctx={ctx} />)}</div>;
          case 'image':
            return <img key={i} src={b.image_url} alt={b.alt_text} className="max-h-64 rounded-sm" />;
          case 'input':
            return (
              <label key={i} className="block text-sm">
                <span className="mb-1 block font-semibold">{b.label?.text}</span>
                <Element el={b.element ?? {}} blockId={b.block_id} ctx={ctx} />
                {b.hint && <span className="text-xs text-slate-500">{b.hint.text}</span>}
              </label>
            );
          case 'rich_text':
            return <div key={i} className="text-sm">{JSON.stringify(b.elements).length > 0 ? richText(b.elements) : null}</div>;
          default:
            return <pre key={i} className="overflow-x-auto text-[10px] text-slate-400">{JSON.stringify(b, null, 1)}</pre>;
        }
      })}
    </div>
  );
}

function richText(elements: Obj[]): ReactNode {
  return elements.map((sec, i) => (
    <div key={i}>{(sec.elements ?? []).map((e: Obj, j: number) => (e.type === 'text' ? <span key={j} className={e.style?.bold ? 'font-bold' : ''}>{e.text}</span> : e.type === 'link' ? <a key={j} href={e.url} className="text-sky-700 underline">{e.text ?? e.url}</a> : e.type === 'emoji' ? <span key={j}>:{e.name}:</span> : null))}</div>
  ));
}
