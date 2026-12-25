import type { Memory } from './api';
import { gigabytes, useWords } from './words';

/** Memory over the last two days. A gap where the server was off stays a gap. */
export function Chart({ samples, memory, limit }: { samples: [number, number, number, number][]; memory: Memory | null; limit: number }) {
    const { t, locale } = useWords();
    if (samples.length < 2) return null;
    const [wide, high] = [600, 120];
    const first = samples[0]![0];
    const last = samples[samples.length - 1]![0];
    const most = Math.max(...samples.map((one) => one[1]));
    const top = Math.max(limit, most, memory?.on ? memory.limit : 0) * 1.05;
    const x = (at: number) => (wide * (at - first)) / Math.max(1, last - first);
    const y = (value: number) => high - (high * value) / top;
    const line = samples.map((one, n) => `${n === 0 || one[0] - samples[n - 1]![0] > 900 ? 'M' : 'L'}${x(one[0]).toFixed(1)} ${y(one[1]).toFixed(1)}`).join('');
    const time = (at: number) => new Intl.DateTimeFormat(locale, { weekday: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(at * 1000));
    return (
        <figure className='palx-chart' dir='ltr'>
            <svg viewBox={`0 0 ${wide} ${high}`} preserveAspectRatio='none' role='img' aria-label={t('memory.chart', { most: gigabytes(most, locale) })}>
                {memory?.on && [memory.warn, memory.limit].map((one, n) => <line key={n} x1={0} x2={wide} y1={y(one)} y2={y(one)} className={n ? 'palx-chart-limit' : 'palx-chart-warn'} />)}
                <path d={line} />
            </svg>
            <figcaption dir='auto'><span>{time(first)}</span><span>{t('memory.most', { most: gigabytes(most, locale) })}</span><span>{time(last)}</span></figcaption>
        </figure>
    );
}
