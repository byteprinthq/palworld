import { Alert, Button, Card, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Mods as Data } from './api';
import { Arrivals } from './Arrivals';
import { Change } from './Changing';
import { Ask, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';

export function Mods() {
    const { t, locale, problem } = useWords();
    const writes = useServerPermission('file.update');
    const query = useRead<Data>('mods', 'mods');
    const [picked, setPicked] = useState<{ on: boolean; active: string[] } | null>(null);
    const [review, setReview] = useState(false);
    const [drop, setDrop] = useState<string | null>(null);
    const take = useChange<unknown, string>((api, file) => api.send('post', 'mods/take', { file }), () => toast.success(t('mods.taken')));
    const clear = useChange<unknown, string>((api, file) => api.send('post', 'worlds/forget', { arrival: file }));
    const remove = useChange((api) => api.send('post', 'mods/drop', { folder: drop }), () => { toast.success(t('worlds.gone')); setDrop(null); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (!data.windows) {
        return (
            <Card title={t('mods.title')}>
                <p>{t('mods.linux')}</p>
                <Quiet>{t('mods.linux_about')}</Quiet>
                <Quiet>{t('mods.players')}</Quiet>
            </Card>
        );
    }
    const before = data.mods.flatMap((one) => (one.on && one.package ? [one.package] : []));
    const now = picked ?? { on: data.on, active: before };
    const changed = now.on !== data.on || now.active.length !== before.length || now.active.some((one) => !before.includes(one));
    return (
        <div className='palx-stack'>
            {data.none && <Alert type='warning'>{t('mods.none_option')}</Alert>}
            {!data.open && <Quiet>{t('stops.plan')}</Quiet>}
            <Card title={t('mods.title')}>
                <Switch checked={now.on} disabled={!writes} onChange={(on) => setPicked({ ...now, on })} label={t('mods.all')} />
                {data.mods.length === 0 ? <Quiet>{t('mods.empty')}</Quiet> : (
                    <ul className='palx-rows'>
                        {data.mods.map((one) => (
                            <Row key={one.folder} title={<Name>{one.name}</Name>} about={listed([one.version, one.author, !one.package ? t('mods.no_info') : !one.server ? t('mods.not_server') : null].filter((each) => typeof each === 'string'), locale)}>
                                {one.package && <Switch checked={now.active.includes(one.package)} disabled={!writes || (!data.open && !one.on)} onChange={(on) => setPicked({ ...now, active: on ? [...now.active, one.package!] : now.active.filter((each) => each !== one.package) })} label={t(now.active.includes(one.package) ? 'on' : 'off')} />}
                                {writes && !one.on && <Small onClick={() => setDrop(one.folder)}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>
            {writes && data.open && (
                <Card title={t('mods.add')}>
                    <Quiet>{t('mods.add_about')}</Quiet>
                    <Arrivals list={data.arrivals} folder='.palworld/arrivals' mod>
                        {(one) => (
                            <>
                                <Small disabled={take.isPending} onClick={() => take.mutate(one.name)}>{t('mods.take')}</Small>
                                <Small disabled={clear.isPending} onClick={() => clear.mutate(one.name)}>{t('delete')}</Small>
                            </>
                        )}
                    </Arrivals>
                    {!!(take.error ?? clear.error) && <p role='alert' className='palx-wrong'>{problem(take.error ?? clear.error)}</p>}
                </Card>
            )}
            {changed && (
                <div className='palx-save'>
                    <span>{t('mods.changed')}</span>
                    <Button isSecondary color='grey' className='palx-text' onClick={() => setPicked(null)}>{t('discard')}</Button>
                    <Button onClick={() => setReview(true)}>{t('save')}</Button>
                </div>
            )}
            <Change open={review} title={t('mods.ask')} go={t('save')} state={data.state} run={(api, how) => api.send('put', 'mods', { ...how, ...now })} onClose={() => setReview(false)} onDone={() => setPicked(null)}>
                <p>{t('mods.ask_about')}</p>
            </Change>
            <Ask open={drop !== null} danger title={t('mods.drop_ask')} go={t('delete')} pending={remove.isPending} error={remove.error} onClose={() => setDrop(null)} onGo={() => remove.mutate()}>
                <p><Name>{drop}</Name></p>
            </Ask>
        </div>
    );
}
