/** Tipe dan helper bersama halaman Lamaran. */

export type StatusValue = 'disiapkan' | 'dilamar' | 'tes' | 'wawancara' | 'ditolak' | 'diterima';

export type StatusOption = { value: StatusValue; label: string };

export type ApplicationRow = {
    id: number;
    company: string;
    position: string;
    status: StatusValue;
    status_label: string;
    applied_on: string | null;
    updated_on: string;
    has_letter: boolean;
    has_pdf: boolean;
    job_url: string | null;
};

const dateFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });

/** "2026-12-10" → "10 Desember 2026". Dibaca sebagai tanggal lokal, bukan UTC, supaya harinya tidak bergeser. */
export function formatDate(iso: string): string {
    const [year, month, day] = iso.slice(0, 10).split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

export const badgeBase = 'inline-block rounded-full px-2.5 py-0.5 text-xs font-medium';

export const statusBadgeClass: Record<StatusValue, string> = {
    disiapkan: 'bg-slate-100 text-slate-700',
    dilamar: 'bg-sky-100 text-sky-800',
    tes: 'bg-violet-100 text-violet-800',
    wawancara: 'bg-amber-100 text-amber-800',
    ditolak: 'bg-red-100 text-red-800',
    diterima: 'bg-emerald-100 text-emerald-800',
};

export const inputClass =
    'mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600';

export type FormAnswer = { question: string; answer: string };

export type ApplicationEventRow = {
    id: number;
    status: StatusValue;
    status_label: string;
    happened_on: string;
    note: string | null;
};

export type ApplicationDetail = {
    id: number;
    company: string;
    position: string;
    status: StatusValue;
    status_label: string;
    source: string | null;
    job_url: string | null;
    applied_on: string | null;
    notes: string | null;
    form_answers: FormAnswer[];
    events: ApplicationEventRow[];
    letter: { format: 'id' | 'en' | null; filename: string | null; saved_on: string | null } | null;
    /** Versi teks untuk kolom isian, tersimpan saat disalin dari form cover letter. */
    plain_letter: { format: 'id' | 'en' | null; text: string; saved_on: string | null } | null;
};
