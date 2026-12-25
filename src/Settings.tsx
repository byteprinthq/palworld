import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission, useNavigationBlocker } from '@pterodactyl/sdk';
import { sure } from './address';
import { useMemo, useState } from 'react';
import { useChange, useRead, type Row, type Sheet, type Value } from './api';
import { Change } from './Changing';
import { Ask, Dot, Name, Pending, Quiet, Small } from './ui';
import { exactly, listed, useWords } from './words';

const GROUPS = ['server', 'progress', 'fight', 'death', 'world', 'bases', 'pvp', 'technical', 'new', 'silent'];
const PRESETS = ['relaxed', 'normal', 'hard', 'pvp', 'light'];
const same = (one: Value, other: Value) => JSON.stringify(one) === JSON.stringify(other);

/** What a setting is called: the maker explains most of them, the others keep the name they have in the file. */
export function useNames() {
    const { t, locale } = useWords();
    const known = (row: { id: string; group: string }) => row.group !== 'silent' && row.group !== 'new';
    // Some names say it all and have no sentence of their own; the name of a word is never shown to people.
    const word = (key: string) => { const found = t(key); return found === key ? '' : found; };
    return {
        name: (row: { id: string; group: string }) => (known(row) && word(`set.${row.id}`)) || row.id,
        help: (row: { id: string; group: string }) => (known(row) ? word(`help.${row.id}`) : ''),
        known,
        said: (row: Row, value: Value): string =>
            row.kind === 'secret' ? t('settings.hidden') : typeof value === 'boolean' ? t(value ? 'on' : 'off') : Array.isArray(value) ? listed(value, locale) || t('settings.none') : value === null || value === '' ? t('settings.none') : row.kind === 'choice' && known(row) && row.choices.includes(String(value)) ? choice(t, row.id, String(value)) : String(value),
    };
}
const known: Record<string, string[]> = { DeathPenalty: ['None', 'Item', 'ItemAndEquipment', 'All'], RandomizerType: ['None', 'Region', 'All'] };
const choice = (t: (key: string) => string, id: string, value: string) => (known[id]?.includes(value) ? t(`choice.${id}_${value}`) : value);

export function Field({ row, value, disabled, onChange }: { row: Row; value: Value; disabled?: boolean; onChange: (value: Value) => void }) {
    const { t } = useWords();
    const id = `palx-${row.id}`;
    const off = disabled || !row.open;
    if (row.kind === 'switch') return <Switch checked={value === true} disabled={off} onChange={onChange} label={t(value ? 'on' : 'off')} />;
    if (row.kind === 'choice') return <Select id={id} disabled={off} value={String(value ?? '')} onChange={(next) => onChange(String(next))} options={row.choices.map((one) => ({ value: one, label: choice(t, row.id, one) }))} />;
    if (row.kind === 'number' || row.kind === 'whole') return <Input id={id} type='number' dir='ltr' inputMode='decimal' disabled={off} min={row.min ?? undefined} max={row.max ?? undefined} step={row.kind === 'whole' ? 1 : 'any'} aria-invalid={wrong(row, value)} value={value === null ? '' : String(value)} onChange={(event) => onChange(event.target.value === '' ? null : Number(event.target.value))} />;
    if (row.kind === 'list') {
        const all = Array.isArray(value) ? value : [];
        return (
            <div className='palx-picks' role='group' aria-labelledby={`${id}-label`}>
                {row.choices.map((one) => <button key={one} type='button' disabled={off} aria-pressed={all.includes(one)} onClick={() => onChange(row.choices.filter((each) => (each === one ? !all.includes(one) : all.includes(each))))}><bdi dir='ltr'>{one}</bdi></button>)}
            </div>
        );
    }
    if (row.kind === 'names') return <textarea id={id} dir='ltr' rows={3} className='palx-area' disabled={off} value={Array.isArray(value) ? value.join('\n') : ''} onChange={(event) => onChange(event.target.value.split(/[\n,]+/).map((one) => one.replace(/[^\w]/g, '')).filter((one, n, all) => one !== '' || n === all.length - 1))} />;
    if (row.kind === 'secret') return <Input id={id} type='password' autoComplete='new-password' maxLength={64} disabled={off} placeholder={t(row.set ? 'settings.is_set' : 'settings.not_set')} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
    return <Input id={id} dir='auto' maxLength={500} disabled={off} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
}
export const wrong = (row: Row, value: Value) => (row.kind === 'number' || row.kind === 'whole') && (typeof value !== 'number' || (row.min !== null && value < row.min) || (row.max !== null && value > row.max) || (row.kind === 'whole' && !Number.isInteger(value)));

export function Settings() {
    const { t, locale, dir, problem } = useWords();
    const { name, help, known, said } = useNames();
    const writes = useServerPermission('file.update');
    const query = useRead<Sheet>('settings', 'settings');
    const [values, setValues] = useState<Record<string, Value>>({});
    const [search, setSearch] = useState('');
    const [only, setOnly] = useState(false);
    const [review, setReview] = useState(false);
    const [closed, setClosed] = useState<string[]>(['technical', 'silent']);
    const [back, setBack] = useState<{ id: string; at: string; changes: Record<string, Value> } | null>(null);
    const [list, setList] = useState(false);
    const forget = useChange((api) => api.send('delete', 'settings/waiting'), () => toast.success(t('settings.forgot')));
    const look = useChange<{ changes: Record<string, Value> }, { id: string; at: string }>((api, one) => api.send('post', 'settings/back', { id: one.id, look: true }), (data, one) => { setList(false); setBack({ ...one, changes: data.changes }); });
    // Asked before the browser goes elsewhere, also to another tab of this page.
    useNavigationBlocker(() => !!query.data?.rows.some((row) => row.id in values && !same(values[row.id]!, row.kind === 'secret' ? '' : row.value)), { confirm: sure(t('leave_page')) });
    const data = query.data;
    const rows = useMemo(() => new Map(data?.rows.map((one) => [one.id, one])), [data]);
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (data.empty) return <Card title={t('tabs.settings')}><Quiet>{t('checks.never_started')}</Quiet></Card>;

    const now = (row: Row): Value => (row.id in values ? values[row.id]! : row.kind === 'secret' ? '' : row.value);
    // An empty word in a list is only the line that is being typed.
    const clean = (value: Value) => (Array.isArray(value) ? value.filter((one) => one !== '') : value);
    const changed = data.rows.filter((row) => row.id in values && (row.kind === 'secret' || !same(clean(values[row.id]!), row.value)));
    const set = (row: Row, value: Value) => setValues((old) => ({ ...old, [row.id]: value }));
    const drop = (id: string) => setValues((old) => Object.fromEntries(Object.entries(old).filter(([key]) => key !== id)));
    const bad = changed.filter((row) => wrong(row, now(row)));
    const wanted = search.trim().toLocaleLowerCase();
    const shown = data.rows.filter((row) => (!only || !row.usual || row.id in values) && (!wanted || `${name(row)} ${row.id} ${help(row)}`.toLocaleLowerCase().includes(wanted)));
    const use = (preset: string) => {
        const next = data.presets[preset] ?? {};
        setValues((old) => ({ ...old, ...next }));
        const count = Object.keys(next).length;
        count ? setReview(true) : toast.success(t('settings.already'));
    };
    const table = (some: Row[], next: (row: Row) => Value) => (
        <ul className='palx-list palx-scroll' dir={dir}>
            {some.map((row) => (
                <li key={row.id}>
                    <span><bdi>{name(row)}</bdi></span>
                    <strong><Name>{said(row, next(row))}</Name></strong>
                    {row.kind !== 'secret' && <span className='palx-was'>{t('settings.was', { value: said(row, row.value) })}</span>}
                </li>
            ))}
        </ul>
    );

    return (
        <div className='palx-stack'>
            {data.trouble === 'cut' || data.trouble === 'empty' ? <Alert type='warning'>{t('settings.cut')}</Alert> : null}
            {data.waiting && (
                <div className='palx-now'>
                    <Dot tone='warn' />
                    <div className='palx-grow'>{t('settings.waiting')}</div>
                    {writes && <Button isSecondary color='grey' className='palx-text' isLoading={forget.isPending} onClick={() => forget.mutate()}>{t('settings.forget')}</Button>}
                </div>
            )}
            {data.event && <Quiet>{t('settings.event', { time: data.event.until ? exactly(data.event.until, locale) : '' })}</Quiet>}
            {writes && (
                <Card title={t('settings.presets')}>
                    <Quiet>{t('settings.presets_about')}</Quiet>
                    <div className='palx-presets'>
                        {PRESETS.map((one) => (
                            <button key={one} type='button' onClick={() => use(one)}>
                                <strong>{t(`preset.${one}`)}</strong>
                                <Quiet>{t(`preset.${one}_about`)}</Quiet>
                            </button>
                        ))}
                    </div>
                </Card>
            )}
            <div className='palx-bar'>
                <Input type='search' aria-label={t('settings.search')} placeholder={t('settings.search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <Small aria-pressed={only} onClick={() => setOnly(!only)}>{t('settings.only')}</Small>
                {data.before.length > 0 && writes && <Small onClick={() => setList(true)}>{t('settings.back')}</Small>}
            </div>
            {shown.length === 0 && <Quiet>{t('settings.nothing')}</Quiet>}
            {GROUPS.filter((group) => shown.some((row) => row.group === group)).map((group) => {
                const open = !!wanted || only || !closed.includes(group);
                return (
                    <section key={group} className='palx-group'>
                        <h3>
                            <button type='button' aria-expanded={open} aria-controls={`palx-group-${group}`} onClick={() => setClosed(closed.includes(group) ? closed.filter((one) => one !== group) : [...closed, group])}>
                                <span>{t(`group.${group}`)}</span>
                                <span className='palx-tag'>{t('settings.count', { count: shown.filter((row) => row.group === group).length })}</span>
                            </button>
                        </h3>
                        {open && (
                            <div id={`palx-group-${group}`} className='palx-fields'>
                                {(group === 'new' || group === 'silent') && <Quiet>{t(`settings.${group}`)}</Quiet>}
                                {shown.filter((row) => row.group === group).map((row) => (
                                    <div key={row.id} className='palx-field'>
                                        <div className='palx-about'>
                                            <label id={`palx-${row.id}-label`} htmlFor={`palx-${row.id}`}>
                                                {row.id in values && changed.includes(row) && <Dot tone='warn' />}
                                                <bdi dir={known(row) ? undefined : 'ltr'}>{name(row)}</bdi>
                                            </label>
                                            {help(row) && <Quiet>{help(row)}</Quiet>}
                                            <Quiet>{[row.min !== null && row.max !== null && t('settings.range', { min: row.min, max: row.max }), !row.usual && row.kind !== 'secret' && row.default !== '' && t('settings.usual', { value: said(row, row.default) })].filter(Boolean).join(' ')}</Quiet>
                                            {!row.open && <Quiet>{t('settings.fixed')}</Quiet>}
                                        </div>
                                        <div className='palx-control'>
                                            <Field row={row} value={now(row)} disabled={!writes} onChange={(value) => (row.kind === 'secret' && value === '' ? drop(row.id) : set(row, value))} />
                                            {row.kind === 'secret' && row.set && row.open && writes && row.id === 'ServerPassword' && <button type='button' className='palx-link' onClick={() => set(row, '')}>{t(values[row.id] === '' ? 'settings.taken' : 'settings.take')}</button>}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                );
            })}
            {changed.length > 0 && (
                <div className='palx-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='palx-text' onClick={() => setValues({})}>{t('discard')}</Button>
                    <Button disabled={bad.length > 0} onClick={() => setReview(true)}>{t('review')}</Button>
                </div>
            )}
            <Change open={review} title={t('settings.ask')} go={t('save')} state={data.state} later={data.later} run={(api, how) => api.send('post', 'settings', { ...how, values: Object.fromEntries(changed.map((row) => [row.id, clean(now(row))])) })} onClose={() => setReview(false)} onDone={() => setValues({})}>
                {bad.length > 0 && <p role='alert' className='palx-wrong'>{t('stops.value_of', { name: name(bad[0]!) })}</p>}
                {table(changed, (row) => clean(now(row)))}
            </Change>
            <Ask open={list} title={t('settings.back')} go={t('job.close')} pending={look.isPending} error={look.error} onClose={() => setList(false)} onGo={() => setList(false)}>
                <Quiet>{t('settings.back_about')}</Quiet>
                <ul className='palx-list palx-scroll'>
                    {data.before.slice(0, 30).map((one) => (
                        <li key={one.id}><span>{exactly(one.at, locale)}</span><Small onClick={() => look.mutate(one)}>{t('settings.compare')}</Small></li>
                    ))}
                </ul>
            </Ask>
            <Change open={back !== null} title={t('settings.back')} go={t('settings.back_go')} state={data.state} later={data.later} run={(api, how) => api.send('post', 'settings/back', { ...how, id: back!.id })} onClose={() => setBack(null)}>
                <p>{t('settings.back_to', { time: back ? exactly(back.at, locale) : '' })}</p>
                {back && Object.keys(back.changes).length === 0 ? <Quiet>{t('settings.already')}</Quiet> : back && table(Object.keys(back.changes).map((id) => rows.get(id)).filter((row) => row !== undefined), (row) => back.changes[row.id]!)}
            </Change>
            {!!(forget.error) && <p role='alert' className='palx-wrong'>{problem(forget.error)}</p>}
        </div>
    );
}
