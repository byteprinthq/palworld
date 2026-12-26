import { Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Job, type More as Data, type Value } from './api';
import { Change, ladder, Lead, LEADS } from './Changing';
import { Chart } from './Chart';
import { Field, useNames, wrong } from './Settings';
import { Ask, Dot, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { ago, exactly, gigabytes, listed, useWords } from './words';
import { mark } from './mark';

export function More() {
    const settings = useServerPermission('ext.palworld.settings');
    const restarts = useServerPermission('ext.palworld.restart');
    const query = useRead<Data>('more', 'more', { every: 60_000 });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    return (
        <div className='palx-stack'>
            <Connection data={data} />
            {settings && <Events data={data} />}
            {restarts && <Restarts key={`r${JSON.stringify(data.restart)}`} data={data} />}
            {restarts && <Watch key={`m${JSON.stringify(data.memory)}`} data={data} />}
            <Done data={data} />
        </div>
    );
}

function Connection({ data }: { data: Data }) {
    const { t } = useWords();
    const [ask, setAsk] = useState(false);
    const [off, setOff] = useState(false);
    const close = useChange((api) => api.send('delete', 'more/connect'), () => { toast.success(t('saved')); setOff(false); });
    const good = data.connected && data.ready !== false;
    return (
        <Card title={t('connect.title')}>
            <p><Dot tone={good ? 'good' : 'warn'} />{t(good ? 'connect.on' : data.connected ? 'connect.half' : 'connect.off')}</p>
            <Quiet>{t('connect.about')}</Quiet>
            {data.connects ? (
                <div className='palx-row'>
                    {!good && <Button onClick={() => setAsk(true)}>{t('connect.go')}</Button>}
                    {data.connected && <Button isSecondary color='grey' className='palx-text' onClick={() => setOff(true)}>{t('connect.end')}</Button>}
                </div>
            ) : !good && <Quiet>{t('connect.owner')}</Quiet>}
            <Change open={ask} title={t('connect.go')} go={t('connect.go')} state={data.state} later run={(api, how) => api.send('post', 'more/connect', how)} onClose={() => setAsk(false)}>
                <p>{t('connect.ask')}</p>
            </Change>
            <Ask open={off} title={t('connect.end')} go={t('connect.end')} pending={close.isPending} error={close.error} onClose={() => setOff(false)} onGo={() => close.mutate()}>
                <p>{t('connect.end_about')}</p>
            </Ask>
        </Card>
    );
}

/** The time a person typed, in the time of their own place. */
const local = (at: Date) => new Date(at.getTime() - at.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);

function Events({ data }: { data: Data }) {
    const { t, locale, problem } = useWords();
    const { name, said } = useNames();
    const files = useServerPermission('file.update');
    const stop = useServerPermission('control.stop');
    const [open, setOpen] = useState(false);
    const [title, setTitle] = useState('');
    const [when, setWhen] = useState<'now' | 'later'>('now');
    const [begin, setBegin] = useState(() => local(new Date(Date.now() + 86_400_000)));
    const [hours, setHours] = useState(48);
    const [weekly, setWeekly] = useState(false);
    const [lead, setLead] = useState(10);
    const [values, setValues] = useState<Record<string, Value>>({});
    const make = useChange((api) => api.send('post', 'more/event', { name: title, hours, weekly, minutes: ladder(lead), values: Object.fromEntries(changed.map((row) => [row.id, values[row.id]])), ...(when === 'later' ? { begin: Math.floor(new Date(begin).getTime() / 1000) } : {}) }), () => { toast.success(t('events.made')); setOpen(false); setValues({}); });
    const end = useChange((api) => api.send('post', 'more/event/end'), () => toast.success(t('events.ending')));
    const off = useChange<unknown, number>((api, id) => api.send('delete', `jobs/${id}`), () => toast.success(t('job.called_off')));
    const changed = data.rows.filter((row) => row.id in values && values[row.id] !== row.value);
    const quick = (id: string, factor: number) => {
        const row = data.rows.find((one) => one.id === id);
        if (row?.open && typeof row.value === 'number') setValues((old) => ({ ...old, [id]: Math.round((row.value as number) * factor * 100) / 100 }));
    };
    const about = (job: Job) => listed(Object.entries(job.about.values ?? {}).map(([id, value]) => { const row = data.rows.find((one) => one.id === id); return row ? `${name(row)} ${said(row, value)}` : `${id} ${String(value)}`; }), locale);
    return (
        <Card title={t('events.title')}>
            <Quiet>{t('events.about')}</Quiet>
            {data.events.length > 0 && (
                <ul className='palx-rows'>
                    {data.events.map((job) => (
                        <Row key={job.id} tone={job.kind === 'event_end' ? 'good' : 'off'} title={<Name>{job.about.name || t('events.nameless')}</Name>} about={<>{t(job.kind === 'event_end' ? 'events.until' : job.weekly ? 'events.from_weekly' : 'events.from', { time: job.due ? exactly(job.due, locale) : '' })}<br />{about(job)}{job.note && <><br />{t(`stops.${job.note}`)}</>}</>}>
                            {job.kind === 'event_end' ? <Small disabled={end.isPending || !stop} onClick={() => end.mutate()}>{t('events.end')}</Small> : <Small disabled={off.isPending} onClick={() => off.mutate(job.id)}>{t('job.call_off')}</Small>}
                        </Row>
                    ))}
                </ul>
            )}
            {!!(end.error ?? off.error) && <p role='alert' className='palx-wrong'>{problem(end.error ?? off.error)}</p>}
            {data.events.length === 0 && (!data.open ? <Quiet>{t('stops.plan')}</Quiet> : files && stop && data.rows.length > 0 && <Button isSecondary color='grey' className='palx-text' onClick={() => { make.reset(); setOpen(true); }}>{t('events.make')}</Button>)}
            <Ask open={open} title={t('events.make')} go={t('events.go')} pending={make.isPending} error={make.error} disabled={changed.length === 0 || changed.some((row) => wrong(row, values[row.id]!)) || hours < 1} onClose={() => setOpen(false)} onGo={() => make.mutate()}>
                <Line id='palx-event-name' label={t('events.name')}><Input id='palx-event-name' dir='auto' maxLength={60} placeholder={t('events.name_example')} value={title} onChange={(event) => setTitle(event.target.value)} /></Line>
                <div className='palx-picks' role='group' aria-label={t('events.quick')}>
                    <Small onClick={() => quick('ExpRate', 2)}>{t('events.double_exp')}</Small>
                    <Small onClick={() => quick('PalCaptureRate', 1.5)}>{t('events.catch')}</Small>
                    <Small onClick={() => { quick('CollectionDropRate', 2); quick('EnemyDropItemRate', 2); }}>{t('events.double_items')}</Small>
                </div>
                <div className='palx-scroll'>
                    {data.rows.map((row) => (
                        <div key={row.id} className='palx-field'>
                            <div className='palx-about'><label htmlFor={`palx-${row.id}`}>{row.id in values && changed.includes(row) && <Dot tone='warn' />}<bdi>{name(row)}</bdi></label><Quiet>{t('events.now', { value: said(row, row.value) })}</Quiet></div>
                            <div className='palx-control'><Field row={row} value={row.id in values ? values[row.id]! : row.value} onChange={(value) => setValues({ ...values, [row.id]: value })} /></div>
                        </div>
                    ))}
                </div>
                <Picks label={t('events.when')} value={when} onChange={setWhen} options={[{ value: 'now', label: t('events.at_once') }, { value: 'later', label: t('events.later') }]} />
                {when === 'later' && <Line id='palx-begin' label={t('events.begin')}><Input id='palx-begin' type='datetime-local' dir='ltr' value={begin} onChange={(event) => setBegin(event.target.value)} /></Line>}
                <Line id='palx-hours' label={t('events.long')}><Input id='palx-hours' type='number' dir='ltr' min={1} max={336} value={String(hours)} onChange={(event) => setHours(Number(event.target.value))} /></Line>
                <Switch checked={weekly} onChange={setWeekly} label={t('events.weekly')} />
                <Lead id='palx-event-lead' value={lead} onChange={setLead} />
                <Quiet>{t('events.restarts')}</Quiet>
            </Ask>
        </Card>
    );
}

function Restarts({ data }: { data: Data }) {
    const { t, locale, problem } = useWords();
    const copies = useServerPermission('ext.palworld.worlds');
    const files = useServerPermission('file.update');
    const old = data.restart;
    const [on, setOn] = useState(old?.on ?? false);
    const [times, setTimes] = useState(old?.times.length ? old.times : ['05:00']);
    const [days, setDays] = useState(old?.days.length ? old.days : [1, 2, 3, 4, 5, 6, 7]);
    const [lead, setLead] = useState(old ? Math.max(0, ...old.minutes) : 10);
    const [message, setMessage] = useState(old?.message ?? '');
    const [copy, setCopy] = useState(old?.copy ?? false);
    const mine = Intl.DateTimeFormat().resolvedOptions().timeZone;
    // Somebody elsewhere set it: their times stay in their zone.
    const zone = old?.on && old.zone ? old.zone : mine;
    const save = useChange((api) => api.send('put', 'more/restart', { on, times: [...new Set(times.filter(Boolean))], days, zone, minutes: ladder(lead), message, copy }), () => toast.success(t('saved')));
    // The first of January 2024 was a Monday.
    const weekday = (n: number) => new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, n)));
    return (
        <Card title={t('plan.title')}>
            {data.note && <p role='alert' className='palx-wrong'>{t(`stops.${data.note}`)}</p>}
            {data.next && <p>{t('overview.next', { time: exactly(new Date(data.next * 1000).toISOString(), locale) })}</p>}
            <div ref={mark} className='palx-ask'>
                <Switch checked={on} onChange={setOn} label={t('plan.on')} />
                {on && (
                    <>
                        <div className='palx-line'>
                            <span className='palx-title'>{t('plan.times')}</span>
                            <div className='palx-row'>
                                {times.map((time, n) => (
                                    <span key={n} className='palx-time'>
                                        <Input type='time' dir='ltr' aria-label={t('plan.time')} value={time} onChange={(event) => setTimes(times.map((one, at) => (at === n ? event.target.value : one)))} />
                                        {times.length > 1 && <Small onClick={() => setTimes(times.filter((_, at) => at !== n))}>{t('plan.remove')}</Small>}
                                    </span>
                                ))}
                                {times.length < 12 && <Small onClick={() => setTimes([...times, '17:00'])}>{t('plan.add')}</Small>}
                            </div>
                            <Quiet>{t('plan.zone', { zone })}</Quiet>
                        </div>
                        <div className='palx-picks' role='group' aria-label={t('plan.days')}>
                            {[1, 2, 3, 4, 5, 6, 7].map((n) => <button key={n} type='button' aria-pressed={days.includes(n)} onClick={() => setDays(days.includes(n) ? days.filter((one) => one !== n) : [...days, n])}>{weekday(n)}</button>)}
                        </div>
                        <Lead id='palx-plan-lead' value={LEADS.includes(lead) ? lead : 10} onChange={setLead} />
                        {lead > 0 && <Line id='palx-plan-message' label={t('restart.message')} help={t('restart.message_about')}><Input id='palx-plan-message' dir='auto' maxLength={200} value={message} onChange={(event) => setMessage(event.target.value)} /></Line>}
                        {copies && files && <Switch checked={copy} onChange={setCopy} label={t('plan.copy')} />}
                    </>
                )}
                {(on || old?.on) && <Button disabled={on && (days.length === 0 || times.every((one) => !one))} isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>}
                {!!save.error && <p role='alert' className='palx-wrong'>{problem(save.error)}</p>}
            </div>
        </Card>
    );
}

function Watch({ data }: { data: Data }) {
    const { dir, t, locale, problem } = useWords();
    const old = data.memory;
    const most = data.limit || 32_768;
    const steps = Array.from({ length: 19 }, (_, n) => Math.max(1024, Math.round((most * (n + 1) * 5) / 100)));
    const near = (value: number) => steps.reduce((one, other) => (Math.abs(other - value) < Math.abs(one - value) ? other : one));
    const [on, setOn] = useState(old?.on ?? false);
    const [warn, setWarn] = useState(near(old?.warn ?? most * 0.75));
    const [limit, setLimit] = useState(near(old?.limit ?? most * 0.9));
    const [lead, setLead] = useState(old ? Math.max(0, ...old.minutes) : 10);
    const save = useChange((api) => api.send('put', 'more/memory', { on, warn: Math.min(warn, limit), limit, minutes: ladder(lead) }), () => toast.success(t('saved')));
    // The panel's choice field reads from left to right, so an Arabic sentence in it says its own direction.
    const whole = (text: string) => (dir ? `\u2067${text}\u2069` : text);
    const options = steps.filter((one, n) => steps.indexOf(one) === n).map((one) => ({ value: String(one), label: whole(data.limit ? t('memory.of', { size: gigabytes(one, locale), percent: Math.round((100 * one) / data.limit) }) : gigabytes(one, locale)) }));
    return (
        <Card title={t('memory.title')}>
            <Quiet>{t('memory.about')}</Quiet>
            <Chart samples={data.samples} memory={old} limit={data.limit} />
            <div ref={mark} className='palx-ask'>
                <Switch checked={on} onChange={setOn} label={t('memory.on')} />
                {on && (
                    <>
                        <Line id='palx-warn' label={t('memory.warn')} help={t('memory.warn_about')}><Select id='palx-warn' value={String(warn)} onChange={(value) => setWarn(Number(value))} options={options} /></Line>
                        <Line id='palx-limit' label={t('memory.restart')} help={t('memory.restart_about')}><Select id='palx-limit' value={String(limit)} onChange={(value) => setLimit(Number(value))} options={options} /></Line>
                        <Lead id='palx-memory-lead' value={LEADS.includes(lead) ? lead : 10} onChange={setLead} />
                    </>
                )}
                {(on || old?.on) && <Button isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>}
                {!!save.error && <p role='alert' className='palx-wrong'>{problem(save.error)}</p>}
            </div>
        </Card>
    );
}

function Done({ data }: { data: Data }) {
    const { t, locale } = useWords();
    if (data.done.length === 0) return null;
    return (
        <Card title={t('done.title')}>
            <ul className='palx-rows'>
                {data.done.map((job) => <Row key={job.id} tone={job.status === 'done' ? 'good' : job.status === 'failed' ? 'bad' : 'off'} title={t(`job.${job.kind}`)} about={listed([ago(job.at, locale), t(`done.${job.status}`), ...(job.status === 'failed' && job.note ? [t(`stops.${job.note}`)] : [])], locale)} />)}
            </ul>
        </Card>
    );
}
