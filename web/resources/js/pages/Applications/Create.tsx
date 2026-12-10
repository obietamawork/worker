import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { inputClass, type StatusOption, type StatusValue } from '../../applications';
import AppLayout from '../../layouts/AppLayout';

type Props = {
    statuses: StatusOption[];
    today: string;
};

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="block text-sm">
            <span className="font-medium text-slate-700">{label}</span>
            {children}
            {error && <span className="mt-1 block text-xs text-red-700">{error}</span>}
        </label>
    );
}

export default function Create({ statuses, today }: Props) {
    const form = useForm({
        company: '',
        position: '',
        status: 'dilamar' as StatusValue,
        happened_on: today,
        source: '',
        job_url: '',
        notes: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/lamaran');
    }

    return (
        <AppLayout>
            <Head title="Tambah lamaran" />
            <Link href="/lamaran" className="text-sm text-teal-700 hover:underline">
                ← Kembali ke Lamaran
            </Link>
            <h1 className="mt-2 text-2xl font-semibold">Tambah lamaran</h1>
            <p className="mt-1 text-sm text-slate-600">
                Untuk lamaran yang tidak memakai surat dari Buat Cover Letter, mis. Easy Apply.
            </p>

            <form onSubmit={submit} className="mt-6 grid max-w-3xl gap-4 sm:grid-cols-2">
                <Field label="Perusahaan *" error={form.errors.company}>
                    <input className={inputClass} value={form.data.company} onChange={(e) => form.setData('company', e.target.value)} />
                </Field>
                <Field label="Posisi *" error={form.errors.position}>
                    <input className={inputClass} value={form.data.position} onChange={(e) => form.setData('position', e.target.value)} />
                </Field>
                <Field label="Status *" error={form.errors.status}>
                    <select
                        className={inputClass}
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value as StatusValue)}
                    >
                        {statuses.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Tanggal *" error={form.errors.happened_on}>
                    <input
                        type="date"
                        className={inputClass}
                        value={form.data.happened_on}
                        onChange={(e) => form.setData('happened_on', e.target.value)}
                    />
                </Field>
                <Field label="Sumber lowongan" error={form.errors.source}>
                    <input
                        className={inputClass}
                        value={form.data.source}
                        onChange={(e) => form.setData('source', e.target.value)}
                        placeholder="JobStreet"
                    />
                </Field>
                <Field label="Link lowongan" error={form.errors.job_url}>
                    <input
                        type="url"
                        className={inputClass}
                        value={form.data.job_url}
                        onChange={(e) => form.setData('job_url', e.target.value)}
                        placeholder="https://"
                    />
                </Field>
                <div className="sm:col-span-2">
                    <Field label="Catatan" error={form.errors.notes}>
                        <textarea
                            className={`${inputClass} h-28`}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                        />
                    </Field>
                </div>
                <div className="sm:col-span-2">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
                    >
                        {form.processing ? 'Menyimpan…' : 'Simpan lamaran'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
