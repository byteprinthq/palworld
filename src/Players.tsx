import { Button, Card, Input, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type People } from './api';
import { Say } from './Overview';
import type { Go } from './Page';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { ago, listed, span, useWords } from './words';

type Doing = { act: 'kick' | 'ban' | 'unban' | 'forget'; id: string; name: string };
const ACCOUNT = /^[a-z][a-z0-9]{1,15}_[0-9A-Za-z-]{1,64}$/;

export function Players({ go }: { go: Go }) {
    const { t, locale } = useWords();
    const query = useRead<People>('players', 'players', { every: 20_000 });
    const [doing, setDoing] = useState<Doing | null>(null);
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [id, setId] = useState('');
    const act = useChange((api) => (doing!.act === 'forget' ? api.send('post', 'players/forget', { id: doing!.id }) : api.send('post', 'players', { act: doing!.act, id: doing!.id, message: reason })), () => {
        toast.success(t(`players.${doing!.act}_done`));
        setDoing(null);
        setId('');
    });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const ask = (next: Doing) => {
        act.reset();
        setReason('');
        setDoing(next);
    };
    const banned = new Set(data.bans?.map((one) => one.id));
    const wanted = search.trim().toLocaleLowerCase();
    const before = data.before.filter((one) => !wanted || `${one.name} ${one.id}`.toLocaleLowerCase().includes(wanted));
    const typed = /^\d{17}$/.test(id.trim()) ? `steam_${id.trim()}` : id.trim();
    return (
        <div className='palx-stack'>
            <Card title={t('players.here')}>
                {!running ? <Quiet>{t('overview.off')}</Quiet> : !data.acts ? <Quiet>{t('players.no_console')}</Quiet> : data.problem ? <Quiet>{t(`stops.${data.problem}`)}</Quiet> : data.players === null ? <Quiet>{t('players.no_answer')}</Quiet> : data.players.length === 0 ? <Quiet>{t('overview.nobody')}</Quiet> : (
                    <ul className='palx-rows'>
                        {data.players.map((one) => (
                            <Row key={one.id} title={<Name>{one.name || one.id}</Name>} about={listed([one.level !== null && t('players.level', { count: one.level }), one.ping !== null && t('players.ping', { count: one.ping }), one.built !== null && t('players.built', { count: one.built })].filter((each) => typeof each === 'string'), locale) || <bdi dir='ltr'>{one.id}</bdi>}>
                                <Small onClick={() => ask({ act: 'kick', id: one.id, name: one.name })}>{t('players.kick')}</Small>
                                <Small onClick={() => ask({ act: 'ban', id: one.id, name: one.name })}>{t('players.ban')}</Small>
                            </Row>
                        ))}
                    </ul>
                )}
                {running && data.acts && <Say />}
                {!data.connected && <div className='palx-row'><Quiet className='palx-grow'>{t('players.connect')}</Quiet><Button isSecondary color='grey' className='palx-text' onClick={() => go('more')}>{t('overview.look')}</Button></div>}
            </Card>

            <Card title={t('players.before')}>
                {data.before.length === 0 ? <Quiet>{t('players.before_none')}</Quiet> : (
                    <>
                        {data.before.length > 8 && <Input type='search' aria-label={t('players.search')} placeholder={t('players.search')} value={search} onChange={(event) => setSearch(event.target.value)} />}
                        <ul className='palx-rows'>
                            {before.slice(0, 100).map((one) => (
                                <Row key={one.id} title={<><Name>{one.name || one.id}</Name>{banned.has(one.id) && <span className='palx-tag'>{t('players.banned')}</span>}</>} about={listed([ago(new Date(one.last * 1000).toISOString(), locale), t('players.played', { time: span(one.minutes, locale) }), ...(one.level !== null ? [t('players.level', { count: one.level })] : [])], locale)}>
                                    {data.acts && running && !banned.has(one.id) && <Small onClick={() => ask({ act: 'ban', id: one.id, name: one.name })}>{t('players.ban')}</Small>}
                                    <Small onClick={() => ask({ act: 'forget', id: one.id, name: one.name })}>{t('players.forget')}</Small>
                                </Row>
                            ))}
                        </ul>
                    </>
                )}
            </Card>

            <Card title={t('players.bans')}>
                {data.bans === null ? <Quiet>{t('overview.no_files')}</Quiet> : data.bans.length === 0 ? <Quiet>{t('players.bans_none')}</Quiet> : (
                    <ul className='palx-rows'>
                        {data.bans.map((one) => (
                            <Row key={one.id} title={one.name ? <Name>{one.name}</Name> : <bdi dir='ltr'>{one.id}</bdi>} about={one.name ? <bdi dir='ltr'>{one.id}</bdi> : undefined}>
                                {data.acts && <Small onClick={() => ask({ act: 'unban', id: one.id, name: one.name ?? one.id })}>{t('players.unban')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {running && data.acts && (
                    <form className='palx-short palx-line' onSubmit={(event) => { event.preventDefault(); if (ACCOUNT.test(typed)) ask({ act: 'ban', id: typed, name: typed }); }}>
                        <Line id='palx-account' label={t('players.by_id')} help={t('players.by_id_about')}>
                            <Input id='palx-account' dir='ltr' maxLength={90} placeholder='steam_76561190000000000' value={id} onChange={(event) => setId(event.target.value)} />
                        </Line>
                        <Small type='submit' disabled={!ACCOUNT.test(typed)}>{t('players.ban')}</Small>
                    </form>
                )}
                <Quiet>{t('players.no_whitelist')}</Quiet>
            </Card>

            <Ask open={doing !== null} title={doing ? t(`players.${doing.act}_ask`, { name: doing.name }) : ''} go={doing ? t(`players.${doing.act}`) : ''} danger={doing?.act === 'ban' || doing?.act === 'kick'} pending={act.isPending} error={act.error} onClose={() => setDoing(null)} onGo={() => act.mutate()}>
                {doing && <Quiet>{t(`players.${doing.act}_about`)}</Quiet>}
                {(doing?.act === 'kick' || doing?.act === 'ban') && (
                    <Line id='palx-reason' label={t('players.reason')}>
                        <Input id='palx-reason' dir='auto' maxLength={200} value={reason} onChange={(event) => setReason(event.target.value)} />
                    </Line>
                )}
            </Ask>
        </div>
    );
}
