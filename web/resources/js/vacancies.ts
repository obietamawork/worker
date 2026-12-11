/** Tipe dan helper bersama halaman Lowongan (props dari VacancyController). */

import type { StatusValue } from './applications';

export type CheckResult = 'memenuhi' | 'tidak' | 'cek';

export type Check = { key: string; label: string; result: CheckResult; detail: string };

export type VacancyTab = 'layak' | 'tidak' | 'sembunyi';

export type ScamFlag = { flag: string; quote: string; source: 'aturan' | 'ai' | string };

/** Nama nilai yang diisi analisis AI karena aturan gratis tidak menemukannya. */
export type AiField = 'location' | 'salary' | 'deadline' | 'ipk_min' | 'age_max' | 'experience_min' | 'grad_years';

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
    scam: ScamFlag[];
    score: { role: string; score: number } | null;
    ai_fields: AiField[];
    analysis: { status: 'ok' | 'gagal' | string; error: string | null } | null;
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

export type AnalysisDetail = {
    status: 'ok' | 'gagal' | string;
    error: string | null;
    model: string;
    cost: number;
    created_at: string | null;
    score_reason: string | null;
    company_fact: string | null;
    sentence_id: string | null;
    sentence_en: string | null;
    major_reason: string | null;
};

export type VacancyDetail = Omit<VacancyRow, 'analysis'> & {
    analysis: AnalysisDetail | null;
    ad_text: string | null;
    snippet: string | null;
    facts: VacancyFactsData | null;
    employment_type: string | null;
    posted_on: string | null;
    created_at: string | null;
};

export type RunKind = 'pantauan' | 'ai' | 'analisis';

export type AiStatus = { enabled: boolean; key_present: boolean };

/** Alasan tombol AI nonaktif, atau undefined kalau siap. */
export function aiHint(ai: AiStatus): string | undefined {
    if (!ai.enabled) return 'Nyalakan mode AI di Pengaturan dulu.';
    if (!ai.key_present) return 'Isi OPENROUTER_API_KEY di web/.env dulu.';

    return undefined;
}

/** Akhiran " (AI)" untuk nilai yang diisi analisis AI. */
export const aiMark = (field: AiField, fields: AiField[]) => (fields.includes(field) ? ' (AI)' : '');

/** Rentang tahun lulus; 9999/1900 adalah batas terbuka dari server. */
export function gradYearsText([from, to]: [number, number]): string {
    if (to >= 9999) return `${from} ke atas`;
    if (from <= 1900) return `${to} ke bawah`;

    return from === to ? `${from}` : `${from}-${to}`;
}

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
