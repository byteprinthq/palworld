import { Button, Card, Input, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Overview as Data } from './api';
import { Change } from './Changing';
import type { Go } from './Page';
import { Dot, Name, Pending, Quiet } from './ui';
import { exactly, gigabytes, listed, span, useWords } from './words';

export function Say() {
    const { t, problem } = useWords();
    const [text, setText] = useState('');
    const say = useChange((api) => api.send('post', 'say', { text }), () => {
        setText('');
        toast.success(t('players.said'));
    });
    return (
        <form className='palx-bar' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
            <Input aria-label={t('players.say')} placeholder={t('players.say')} dir='auto' maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />
            <Button type='submit' isSecondary color='grey' className='palx-text' disabled={!text.trim()} isLoading={say.isPending}>{t('players.send')}</Button>
            {!!say.error && <p role='alert' className='palx-wrong'>{problem(say.error)}</p>}
        </form>
    );
}

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const start = useServerPermission('control.start');
    const speaks = useServerPermission('control.console');
    const restarts = useServerPermission('ext.palworld.restart');
    const players = useServerPermission('ext.palworld.players');
    const query = useRead<Data>('overview', 'overview', { every: 12_000 });
    const [ask, setAsk] = useState(false);
    const power = useChange((api) => api.power('start'));
    const save = useChange((api) => api.send('post', 'save'), () => toast.success(t('overview.saved')));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const { look, memory } = data;
    // The panel says "running" long before the game lets anybody in.
    const coming = running && data.way === 'door' && data.reads && !look && data.up < 300;
    return (
        <div className='palx-stack'>
            <dl className='palx-facts'>
                <div>
                    <dt>{t('overview.server')}</dt>
                    <dd><Dot tone={coming ? 'warn' : running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />{t(coming ? 'state.starting' : `state.${data.state}`)}</dd>
                    <Quiet>{data.name ? <Name>{data.name}</Name> : t('overview.no_name')}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.players')}</dt>
                    <dd>{!running ? '0' : look ? t('overview.of', { count: look.count, most: look.most ?? data.most ?? '?' }) : t('overview.unknown')}</dd>
                    <Quiet>{look?.players.length ? <Name>{listed(look.players.slice(0, 6).map((one) => one.name), locale)}</Name> : look ? t('overview.nobody') : t(running ? 'overview.not_asked' : 'overview.off')}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.memory')}</dt>
                    <dd><bdi>{gigabytes(running ? memory.now : 0, locale)}</bdi></dd>
                    <Quiet>{memory.limit ? t('overview.limit', { most: gigabytes(memory.limit, locale) }) : t('overview.no_limit')}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.world')}</dt>
                    <dd>{look?.days !== null && look?.days !== undefined ? t('overview.day', { count: look.days }) : t('overview.unknown')}</dd>
                    <Quiet>{look ? [look.fps !== null && t('overview.fps', { count: Math.round(look.fps) }), look.bases !== null && t('overview.bases', { count: look.bases })].filter(Boolean).join(locale.startsWith('zh') ? '，' : locale.startsWith('ar') ? '، ' : ', ') : t(running ? 'overview.not_asked' : 'overview.off')}</Quiet>
                </div>
            </dl>

            <Card title={t('overview.now')}>
                {!data.reads ? (
                    <Quiet>{t('overview.no_files')}</Quiet>
                ) : (
                    <ul className='palx-rows'>
                        {!data.problems.some((one) => one.level === 'bad') && <li className='palx-row'><Dot tone='good' /><div className='palx-grow'>{t('overview.fine')}</div></li>}
                        {data.event && <li className='palx-row'><Dot tone='good' /><div className='palx-grow'>{t('overview.event', { name: data.event.name || t('events.nameless'), time: data.event.until ? exactly(data.event.until, locale) : '' })}</div></li>}
                        {data.problems.map((one) => (
                            <li key={one.word} className='palx-row'>
                                <Dot tone={one.level === 'bad' ? 'bad' : 'off'} />
                                <div className='palx-grow'>{t(`checks.${one.word}`, one.about)}</div>
                                {one.to && <Button isSecondary color='grey' className='palx-text' onClick={() => go(one.to!)}>{t('overview.look')}</Button>}
                            </li>
                        ))}
                        {data.next && <li className='palx-row'><Dot tone='off' /><div className='palx-grow'>{t('overview.next', { time: exactly(new Date(data.next * 1000).toISOString(), locale) })}</div></li>}
                    </ul>
                )}
            </Card>

            <Card title={t('overview.quick')}>
                <div className='palx-row'>
                    {data.state === 'offline' && start && <Button isLoading={power.isPending} onClick={() => power.mutate()}>{t('overview.start')}</Button>}
                    {running && restarts && <Button isSecondary color='grey' className='palx-text' onClick={() => setAsk(true)}>{t('overview.restart')}</Button>}
                    {running && restarts && speaks && <Button isSecondary color='grey' className='palx-text' isLoading={save.isPending} onClick={() => save.mutate()}>{t('overview.save')}</Button>}
                </div>
                {running && players && speaks && <Say />}
                {!!(power.error ?? save.error) && <p role='alert' className='palx-wrong'>{problem(power.error ?? save.error)}</p>}
            </Card>

            <Card title={t('overview.about')}>
                <dl className='palx-pairs'>
                    {data.address && <div><dt>{t('overview.address')}</dt><dd><bdi dir='ltr'>{data.address}</bdi></dd></div>}
                    <div><dt>{t('overview.version')}</dt><dd>{data.version ? <bdi dir='ltr'>{data.version}</bdi> : t('overview.unknown')}</dd></div>
                    <div><dt>{t('overview.lobby')}</dt><dd>{t(data.lobby ? 'overview.lobby_on' : 'overview.lobby_off')}</dd></div>
                    {running && <div><dt>{t('overview.up')}</dt><dd>{span(data.up / 60, locale)}</dd></div>}
                </dl>
            </Card>
            <Change open={ask} title={t('overview.restart')} go={t('overview.restart')} state={data.state} run={(api, how) => api.send('post', 'restart', how)} onClose={() => setAsk(false)}>
                <p>{t('restart.about')}</p>
            </Change>
        </div>
    );
}
