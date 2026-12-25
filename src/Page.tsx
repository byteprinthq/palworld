import { PageHeading, ServerContentBlock, Spinner, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, type ComponentType } from 'react';
import { useAddress } from './address';
import { Now } from './Changing';
import { Mods } from './Mods';
import { More } from './More';
import { Overview } from './Overview';
import { Players } from './Players';
import { Settings } from './Settings';
import { useWords } from './words';
import { Version } from './Version';
import { Worlds } from './Worlds';

export type Go = (part: string, instead?: boolean) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, settings: Settings, players: Players, worlds: Worlds, mods: Mods, version: Version, more: More };

export default function Page() {
    const { t, silent, dir } = useWords();
    const list = useServerPermission('file.read');
    const content = useServerPermission('file.read-content');
    const reads = list && content;
    const settings = useServerPermission('ext.palworld.settings');
    const players = useServerPermission('ext.palworld.players');
    const worlds = useServerPermission('ext.palworld.worlds');
    const mods = useServerPermission('ext.palworld.mods');
    const restart = useServerPermission('ext.palworld.restart');
    const open = ['overview', reads && settings && 'settings', players && 'players', reads && worlds && 'worlds', reads && mods && 'mods', reads && 'version', (restart || settings) && 'more'].filter((one) => typeof one === 'string');
    const [chosen, go] = useAddress();
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`palx-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part, silent]);

    // On a slow panel the words take a while. The sign says that something comes.
    if (silent) return <div className='palx-waiting'><Spinner /></div>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='palx-page'>
                <PageHeading title={t('title')} description={t('about')} />
                <div role='tablist' data-game-parts aria-label={t('title')} className='palx-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`palx-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='palx-part'
                            tabIndex={part === one ? 0 : -1}
                            className='palx-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next, true);
                                document.getElementById(`palx-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <Now />
                <div role='tabpanel' id='palx-part' aria-labelledby={`palx-tab-${part}`} key={part} className='palx-part'>
                    <Part go={go} />
                </div>
            </div>
        </ServerContentBlock>
    );
}
