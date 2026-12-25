import { Alert, Button, Card, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Arrival, type Job, type Worlds as Data } from './api';
import { Arrivals } from './Arrivals';
import { Change } from './Changing';
import { Ask, Pending, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, size, useWords } from './words';

type Doing = { what: 'back'; copy: string; world: string; at: string } | { what: 'own'; world: string; own: string; at: string } | { what: 'choose'; world: string } | { what: 'fresh' } | { what: 'take'; file: Arrival } | { what: 'drop'; world: string } | { what: 'forget'; copy: string; at: string } | { what: 'clear'; file: string };

export function Worlds() {
    const { t, locale, problem } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update'), useServerPermission('file.delete'), useServerPermission('file.archive')].every(Boolean);
    const loads = useServerPermission('file.read-content');
    const query = useRead<Data>('worlds', 'worlds');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [all, setAll] = useState(false);
    const [choose, setChoose] = useState(true);
    const copy = useChange<{ job: Job }, string>((api, world) => api.send('post', 'worlds/copy', { world }), () => toast.success(t('worlds.copying')));
    const link = useChange<{ url: string }, string>((api, copy) => api.get('worlds/link', { copy }), (data) => { location.href = data.url; });
    const done = () => setDoing(null);
    const drop = useChange((api) => api.send('post', doing!.what === 'drop' ? 'worlds/drop' : 'worlds/forget', doing!.what === 'drop' ? { world: doing!.world } : doing!.what === 'clear' ? { arrival: doing!.file } : doing!.what === 'forget' ? { copy: doing!.copy } : {}), () => { toast.success(t('worlds.gone')); done(); });
    const beside = useChange<{ job: Job }, string>((api, file) => api.send('post', 'worlds/take', { file, choose: false }), () => { toast.success(t('worlds.taking')); done(); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const loaded = data.worlds.find((one) => one.loaded);
    const own = loaded?.own ?? [];
    const short = (id: string) => <bdi dir='ltr' className='palx-code'>{id.length > 14 ? `${id.slice(0, 8)}…${id.slice(-4)}` : id}</bdi>;
    const moves = doing && ['back', 'own', 'choose', 'fresh', 'take'].includes(doing.what);
    const removes = doing && ['drop', 'forget', 'clear'].includes(doing.what);
    return (
        <div className='palx-stack'>
            <Card title={t('worlds.worlds')}>
                {data.worlds.length === 0 ? <Quiet>{t('worlds.none')}</Quiet> : (
                    <ul className='palx-rows'>
                        {data.worlds.map((one) => (
                            <Row key={one.id} tone={one.state === 'cut' || one.state === 'foreign' ? 'bad' : one.loaded ? 'good' : 'off'} title={<>{t(one.loaded ? 'worlds.loaded' : 'worlds.other')} {short(one.id)}</>} about={listed([size(one.size, locale), t('worlds.people', { count: one.people }), ...(one.changed ? [t('worlds.saved', { time: ago(one.changed, locale) })] : []), ...(one.state === 'cut' ? [t('worlds.cut')] : [])], locale)}>
                                {writes && <Small disabled={copy.isPending} onClick={() => copy.mutate(one.id)}>{t('worlds.copy')}</Small>}
                                {writes && !one.loaded && <Small onClick={() => setDoing({ what: 'choose', world: one.id })}>{t('worlds.choose')}</Small>}
                                {writes && !one.loaded && <Small onClick={() => setDoing({ what: 'drop', world: one.id })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {loaded?.rules && <Alert type='warning'>{t('checks.world_rules')}</Alert>}
                {!!(copy.error) && <p role='alert' className='palx-wrong'>{problem(copy.error)}</p>}
                {writes && <Button isSecondary color='grey' className='palx-text' onClick={() => setDoing({ what: 'fresh' })}>{t('worlds.fresh')}</Button>}
            </Card>

            <Card title={t('worlds.copies')}>
                <Quiet>{t('worlds.copies_about')}{data.most > 0 && ` ${t('worlds.most', { count: data.most })}`}</Quiet>
                {data.copies.length === 0 ? <Quiet>{t('worlds.copies_none')}</Quiet> : (
                    <ul className='palx-rows'>
                        {data.copies.map((one) => (
                            <Row key={one.id} title={exactly(one.at, locale)} about={listed([t(`worlds.why_${one.why}`), size(one.size, locale), ...(one.by ? [one.by] : [])], locale)}>
                                {writes && <Small onClick={() => setDoing({ what: 'back', copy: one.id, world: one.world, at: one.at })}>{t('worlds.back')}</Small>}
                                {one.packed && loads && <Small onClick={() => link.mutate(one.id)}>{t('worlds.download')}</Small>}
                                {writes && <Small onClick={() => setDoing({ what: 'forget', copy: one.id, at: one.at })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {!!link.error && <p role='alert' className='palx-wrong'>{problem(link.error)}</p>}
            </Card>

            {loaded && (
                <Card title={t('worlds.own')}>
                    <Quiet>{t('worlds.own_about')}</Quiet>
                    {own.length === 0 ? <Quiet>{t('worlds.own_none')}</Quiet> : (
                        <ul className='palx-rows'>
                            {(all ? own : own.slice(0, 6)).map((one) => <Row key={one.id} title={exactly(one.at, locale)} about={ago(one.at, locale)}>{writes && <Small onClick={() => setDoing({ what: 'own', world: loaded.id, own: one.id, at: one.at })}>{t('worlds.back')}</Small>}</Row>)}
                        </ul>
                    )}
                    {own.length > 6 && <Small onClick={() => setAll(!all)}>{t(all ? 'worlds.fewer' : 'worlds.more', { count: own.length })}</Small>}
                </Card>
            )}

            {writes && (
                <Card title={t('worlds.move')}>
                    <Quiet>{t('worlds.move_about')}</Quiet>
                    <ul className='palx-how'>
                        {['host', 'coop', 'pack'].map((one) => <li key={one}>{t(`worlds.move_${one}`)}</li>)}
                    </ul>
                    <Arrivals list={data.arrivals} folder={data.folder} mod={false}>
                        {(one) => (
                            <>
                                <Small onClick={() => setDoing({ what: 'take', file: one })}>{t('worlds.take')}</Small>
                                <Small onClick={() => setDoing({ what: 'clear', file: one.name })}>{t('delete')}</Small>
                            </>
                        )}
                    </Arrivals>
                </Card>
            )}

            {moves && doing.what === 'take' && !choose ? (
                <Ask open title={t('worlds.take_ask')} go={t('worlds.take')} pending={beside.isPending} error={beside.error} onClose={done} onGo={() => beside.mutate(doing.file.name)}>
                    <p>{t('worlds.take_about')}</p>
                    <Switch checked={choose} onChange={setChoose} label={t('worlds.take_choose')} />
                </Ask>
            ) : (
                <Change
                    open={!!moves}
                    title={doing && moves ? t(`worlds.${doing.what === 'own' ? 'back' : doing.what}_ask`) : ''}
                    go={doing && moves ? t(doing.what === 'own' ? 'worlds.back' : `worlds.${doing.what}`) : ''}
                    state={data.state}
                    run={(api, how) => (doing!.what === 'back' ? api.send('post', 'worlds/back', { ...how, copy: doing!.copy }) : doing!.what === 'own' ? api.send('post', 'worlds/back', { ...how, world: doing!.world, own: doing!.own }) : doing!.what === 'take' ? api.send('post', 'worlds/take', { ...how, file: doing!.file.name, choose: true }) : api.send('post', 'worlds/choose', { ...how, world: doing!.what === 'choose' ? doing!.world : null }))}
                    onClose={done}
                >
                    {doing && moves && <p>{t(`worlds.${doing.what === 'own' ? 'back' : doing.what}_about`, { time: 'at' in doing ? exactly(doing.at, locale) : '' })}</p>}
                    {doing?.what === 'back' && loaded && doing.world !== loaded.id && <p>{t('worlds.back_other')}</p>}
                    {doing?.what === 'take' && <Switch checked={choose} onChange={setChoose} label={t('worlds.take_choose')} />}
                </Change>
            )}
            <Ask open={!!removes} danger title={doing && removes ? t(`worlds.${doing.what}_ask`) : ''} go={t('delete')} pending={drop.isPending} error={drop.error} onClose={() => { drop.reset(); done(); }} onGo={() => drop.mutate()}>
                <p>{doing && removes ? t(`worlds.${doing.what}_about`, { time: 'at' in doing ? exactly(doing.at, locale) : '' }) : ''}</p>
            </Ask>
        </div>
    );
}
