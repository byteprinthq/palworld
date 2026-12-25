import { Button, Card, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useRead, type Version as Data } from './api';
import { Change } from './Changing';
import { Dot, Name, Pending, Quiet, Row } from './ui';
import { day, exactly, useWords } from './words';

export function Version() {
    const { t, locale } = useWords();
    const restarts = useServerPermission('ext.palworld.restart');
    const packs = useServerPermission('file.archive');
    const query = useRead<Data>('version', 'version');
    const [ask, setAsk] = useState(false);
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const { now } = data;
    const can = data.auto !== null && (data.auto || data.turns);
    return (
        <div className='palx-stack'>
            <Card title={t('version.title')}>
                <p className='palx-title'><Dot tone={data.newer ? 'warn' : data.newest && now.version ? 'good' : 'off'} />{t(data.newer ? 'version.old' : !now.version ? 'version.unknown' : data.newest ? 'version.newest' : 'version.not_asked')}</p>
                <dl className='palx-pairs'>
                    <div><dt>{t('version.installed')}</dt><dd>{now.version ? <bdi dir='ltr'>{now.version}</bdi> : t('overview.unknown')}</dd></div>
                    <div><dt>{t('version.out')}</dt><dd>{data.newest ? <bdi dir='ltr'>{data.newest}</bdi> : t(data.asks ? 'overview.unknown' : 'version.off')}</dd></div>
                    {now.build && <div><dt>{t('version.build')}</dt><dd><bdi dir='ltr'>{now.build}</bdi></dd></div>}
                    {now.changed && <div><dt>{t('version.since')}</dt><dd>{exactly(now.changed, locale)}</dd></div>}
                    {data.branch && <div><dt>{t('version.branch')}</dt><dd><bdi dir='ltr'>{data.branch}</bdi></dd></div>}
                </dl>
                <Quiet>{t(data.auto === null ? 'version.auto_none' : data.auto ? 'version.auto_on' : 'version.auto_off')}</Quiet>
                {restarts && packs && can && <Button isSecondary={!data.newer} color={data.newer ? 'primary' : 'grey'} className={data.newer ? undefined : 'palx-text'} onClick={() => setAsk(true)}>{t('version.update')}</Button>}
                <Quiet>{t('version.no_way_back')}</Quiet>
            </Card>
            <Card title={t('version.news')}>
                {data.all === null || data.all.length === 0 ? <Quiet>{t(data.asks ? 'version.no_news' : 'version.off')}</Quiet> : (
                    <ul className='palx-rows'>
                        {data.all.map((one) => <Row key={one.version} title={<Name>{one.title}</Name>} about={day(new Date(one.at * 1000).toISOString(), locale)}>{one.url && <a className='palx-small' href={one.url} target='_blank' rel='noreferrer noopener'>{t('version.read')}</a>}</Row>)}
                    </ul>
                )}
            </Card>
            <Change open={ask} title={t('version.update')} go={t('version.update')} state={data.state} run={(api, how) => api.send('post', 'version', how)} onClose={() => setAsk(false)}>
                <p>{t('version.update_about')}</p>
            </Change>
        </div>
    );
}
