import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { answered } from './here';

export type Value = string | number | boolean | string[] | null;
export interface Job {
    id: number;
    kind: string;
    status: 'waiting' | 'running' | 'done' | 'failed' | 'cancelled';
    step: string;
    note: string | null;
    cancellable: boolean;
    due: string | null;
    at: string;
    zero: number | null;
    about: { name?: string; count?: number; rules?: boolean; host?: boolean; world?: string; values?: Record<string, Value>; hours?: number };
}
export interface EventNow {
    values: string[];
    until: string | null;
    name: string;
}
export interface Player {
    id: string;
    name: string;
    account: string | null;
    level: number | null;
    ping: number | null;
    built: number | null;
}
export interface Overview {
    state: string;
    reads: boolean;
    memory: { now: number; limit: number };
    up: number;
    way: 'door' | 'console' | null;
    job: Job | null;
    event: EventNow | null;
    next: number | null;
    look: { players: Player[]; count: number; fps: number | null; days: number | null; bases: number | null; most: number | null; uptime: number | null } | null;
    problems: { word: string; level: 'bad' | 'note'; about: Record<string, string | number>; to: string | null }[];
    version: string | null;
    name: string | null;
    most: number | null;
    lobby: boolean;
    address: string | null;
}
export interface Row {
    id: string;
    group: string;
    kind: 'secret' | 'switch' | 'number' | 'whole' | 'choice' | 'text' | 'list' | 'names' | 'word' | 'raw';
    value: Value;
    default: Value;
    set: boolean;
    usual: boolean;
    min: number | null;
    max: number | null;
    choices: string[];
    open: boolean;
    egg: boolean;
    heavy: boolean;
}
export interface Sheet {
    state: string;
    rows: Row[];
    trouble: 'missing' | 'empty' | 'cut' | null;
    empty: boolean;
    waiting: boolean;
    later: boolean;
    presets: Record<string, Record<string, Value>>;
    before: { id: string; at: string }[];
    event: EventNow | null;
    helper: boolean;
    folder: string;
}
export interface People {
    state: string;
    way: 'door' | 'console' | null;
    problem: string | null;
    connected: boolean;
    players: Player[] | null;
    most: number | null;
    acts: boolean;
    bans: { id: string; name: string | null }[] | null;
    before: { id: string; name: string; level: number | null; minutes: number; last: number }[];
}
export interface Arrival {
    name: string;
    size: number;
    changed: string;
}
export interface Worlds {
    state: string;
    worlds: { id: string; loaded: boolean; size: number; changed: string; people: number; rules: boolean; state: 'whole' | 'cut' | 'foreign' | 'unsure' | 'missing'; own: { id: string; at: string }[] }[];
    copies: { id: string; at: string; world: string; why: string; by: string | null; size: number; packed: boolean }[];
    arrivals: Arrival[];
    most: number;
    folder: string;
}
export interface Mods {
    windows: boolean;
    state: string;
    open: boolean;
    on: boolean;
    none: boolean;
    folder: string;
    mods: { folder: string; package: string | null; name: string; version: string | null; author: string | null; server: boolean; on: boolean }[];
    arrivals: Arrival[];
}
export interface Version {
    state: string;
    now: { version: string | null; build: string | null; changed: string | null };
    newest: string | null;
    newer: boolean;
    all: { version: string; title: string; url: string | null; at: number }[] | null;
    asks: boolean;
    auto: boolean | null;
    turns: boolean;
    branch: string | null;
}
export interface Restart {
    on: boolean;
    times: string[];
    days: number[];
    zone: string;
    minutes: number[];
    message: string;
    copy: boolean;
}
export interface Memory {
    on: boolean;
    warn: number;
    limit: number;
    minutes: number[];
}
export interface More {
    state: string;
    connected: boolean;
    ready: boolean | null;
    connects: boolean;
    restart: Restart | null;
    memory: Memory | null;
    next: number | null;
    note: string | null;
    samples: [number, number, number, number][];
    limit: number;
    rows: Row[];
    open: boolean;
    event: EventNow | null;
    events: (Job & { until: number | null; weekly: boolean })[];
    done: Job[];
}

/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as { response?: { data?: { stop?: string } } } | null)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as { response?: { data?: { about?: Record<string, string | number> } } } | null)?.response?.data?.about ?? {};

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/palworld`;
    const client = useQueryClient();
    const key = (name: string) => ['palworld', uuid, name];
    return {
        uuid,
        key,
        client,
        /** Everything on the page may be old after a change. The question whether the page is shown at all is not. */
        renew: () => client.invalidateQueries({ queryKey: ['palworld', uuid], predicate: (query) => query.queryKey[2] !== 'here' }),
        get: async <T>(path: string, params?: object) => answered<T>((await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data),
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => answered<T>((await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data),
        power: (signal: 'start' | 'stop' | 'restart' | 'kill') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}
export type Api = ReturnType<typeof useApi>;

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean } = {}) {
    const api = useApi();
    return useQuery({ queryKey: api.key(name), queryFn: () => api.get<T>(path), staleTime: 8000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

export function useChange<T, V = void>(run: (api: Api, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    return useMutation({
        mutationFn: (value: V) => run(api, value),
        onSuccess: (data, value) => {
            void api.renew();
            done?.(data, value);
        },
    });
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: Api, mod: boolean, file: File, onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string; most: number }>('post', 'worlds/upload', { mod });
    if (to.most && file.size > to.most * 1_048_576) throw { response: { data: { stop: 'too_large', about: { most: to.most, folder: to.folder } } } };
    const body = new FormData();
    body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const fail = () => reject({ response: { data: { stop: 'upload' } } });
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : fail());
        request.onerror = fail;
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}
