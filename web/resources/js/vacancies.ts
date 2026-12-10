/** Tipe dan helper bersama halaman Lowongan (props dari VacancyController). */

import type { StatusValue } from './applications';

export type CheckResult = 'memenuhi' | 'tidak' | 'cek';

export type Check = { key: string; label: string; result: CheckResult; detail: string };

export type VacancyTab = 'layak' | 'tidak' | 'sembunyi';

export type VacancyRow = {
    id: number;
    url: string;
    domain: string;
    source: 'ai' | 'pantauan' | string;
    company: string | null;
    position: string | null;
    title: string | null;
    location: string | null;
    salary: string | null;
    deadline: string | null;
    days_left: number | null;
    read_status: 'ok' | 'gagal' | string;
    read_error: string | null;
    checks: Check[];
    failed: boolean;
    bond: string | null;
    diploma_hold: string | null;
    hidden_reason: string | null;
    application: { id: number; status: StatusValue; status_label: string } | null;
};

export type VacancyFactsData = {
    ipk_min?: number | null;
    age_max?: number | null;
    experience_min?: number | null;
    grad_years?: [number, number] | null;
    majors?: string | null;
    bond?: string | null;
    diploma_hold?: string | null;
    salary?: string | null;
    deadline?: string | null;
};

export type VacancyDetail = VacancyRow & {
    ad_text: string | null;
    snippet: string | null;
    facts: VacancyFactsData | null;
    employment_type: string | null;
    posted_on: string | null;
    created_at: string | null;
};

export type RunKind = 'pantauan' | 'ai';

export type Run = {
    id: number;
    status: 'queued' | 'running' | 'done' | 'failed';
    message: string | null;
    summary: Record<string, unknown> | null;
    created_at: string | null;
    finished_at: string | null;
    stuck: boolean;
};

export const STUCK_MESSAGE = 'Menunggu worker. Pastikan container worker berjalan: docker compose up -d worker';

export const sourceLabel = (source: string) => (source === 'ai' ? 'AI' : 'Pantauan');

export const checkChip: Record<CheckResult, { icon: string; className: string }> = {
    memenuhi: { icon: '✔', className: 'bg-emerald-100 text-emerald-800' },
    tidak: { icon: '✖', className: 'bg-red-100 text-red-800' },
    cek: { icon: '?', className: 'bg-amber-100 text-amber-800' },
};

/** "Perusahaan · Posisi", atau judul halaman bila keduanya belum terbaca. */
export function vacancyHeading(v: VacancyRow): { text: string; incomplete: boolean } {
    if (v.company && v.position) return { text: `${v.company} · ${v.position}`, incomplete: false };

    return { text: v.company ?? v.position ?? v.title ?? v.domain, incomplete: true };
}
