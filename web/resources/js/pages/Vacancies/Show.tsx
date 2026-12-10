import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { badgeBase, formatDate, inputClass, statusBadgeClass } from '../../applications';
import Field from '../../components/Field';
import AppLayout from '../../layouts/AppLayout';
import { checkChip, sourceLabel, vacancyHeading, type VacancyDetail } from '../../vacancies';

type Props = { vacancy: VacancyDetail };

function factRows(v: VacancyDetail): [string, string][] {
    const f = v.facts ?? {};
    const rows: [string, string | null][] = [
        ['Lokasi', v.location],
        ['Jenis pekerjaan', v.employment_type],
        ['Gaji', v.salary ?? 'Tidak dicantumkan'],
        ['Batas waktu', v.deadline ? formatDate(v.deadline) : null],
        ['Diunggah', v.posted_on ? formatDate(v.posted_on) : null],
        ['IPK minimal', f.ipk_min != null ? f.ipk_min.toFixed(2).replace('.', ',') : null],
        ['Usia maksimal', f.age_max != null ? `${f.age_max} tahun` : null],
        ['Pengalaman minimal', f.experience_min != null ? (f.experience_min === 0 ? 'Lulusan baru diterima' : `${f.experience_min} tahun`) : null],
        ['Tahun lulus', f.grad_years ? (f.grad_years[0] === f.grad_years[1] ? `${f.grad_years[0]}` : `${f.grad_years[0]}-${f.grad_years[1]}`) : null],
        ['Jurusan', f.majors ?? null],
    ];

    return rows.filter((row): row is [string, string] => row[1] !== null && row[1] !== '');
}

export default function Show({ vacancy }: Props) {
    const heading = vacancyHeading(vacancy);
    const form = useForm({ company: vacancy.company ?? '', position: vacancy.position ?? vacancy.title ?? '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/lowongan/${vacancy.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title={heading.text} />
            <Link href="/lowongan" className="text-sm text-teal-700 hover:underline">
                ← Kembali ke Lowongan
            </Link>

            <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                <span className={`${badgeBase} ${vacancy.source === 'ai' ? 'bg-violet-100 text-violet-800' : 'bg-teal-100 text-teal-800'}`}>
                    {sourceLabel(vacancy.source)}
                </span>
                <span>{vacancy.domain}</span>
                {vacancy.days_left !== null && (
                    <span className={vacancy.days_left <= 3 ? 'font-semibold text-red-700' : ''}>⏰ {vacancy.days_left} hari</span>
                )}
                {vacancy.application && (
                    <Link href={`/lamaran/${vacancy.application.id}`} className={`${badgeBase} ${statusBadgeClass[vacancy.application.status]}`}>
                        {vacancy.application.status_label}
                    </Link>
                )}
            </div>
            <h1 className="mt-1 text-2xl font-semibold">{heading.text}</h1>
            {heading.incomplete && <p className="text-sm text-amber-800">Perusahaan/posisi belum terbaca. Perbaiki di bawah.</p>}

            <a
                href={vacancy.url}
                target="_blank"
                rel="noopener noreferrer"
                className="mt-2 inline-block break-all text-sm text-teal-700 hover:underline"
            >
                ↗ {vacancy.url}
            </a>

            {vacancy.read_status === 'gagal' && <p className="mt-3 text-sm text-red-700">Gagal dibaca: {vacancy.read_error}</p>}
            {vacancy.hidden_reason && <p className="mt-3 text-sm text-slate-600">Disembunyikan: {vacancy.hidden_reason}</p>}

            <div className="mt-6 grid gap-6 md:grid-cols-3">
                <div className="space-y-6 md:col-span-2">
                    {vacancy.checks.length > 0 && (
                        <section>
                            <h2 className="text-lg font-semibold">Cek syarat</h2>
                            <ul className="mt-2 space-y-1">
                                {vacancy.checks.map((c) => (
                                    <li key={c.key} className="flex items-start gap-2 text-sm">
                                        <span className={`${badgeBase} ${checkChip[c.result].className}`}>
                                            {checkChip[c.result].icon} {c.label}
                                        </span>
                                        <span className="text-slate-700">{c.detail}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {(vacancy.bond || vacancy.diploma_hold) && (
                        <section className="space-y-1">
                            {vacancy.bond && <p className="text-sm text-red-700">⚠ Ikatan dinas: {vacancy.bond}</p>}
                            {vacancy.diploma_hold && <p className="text-sm text-red-700">⚠ Penahanan ijazah: {vacancy.diploma_hold}</p>}
                        </section>
                    )}

                    {vacancy.snippet && (
                        <section>
                            <h2 className="text-lg font-semibold">Cuplikan hasil pencarian</h2>
                            <p className="mt-2 whitespace-pre-line text-sm text-slate-700">{vacancy.snippet}</p>
                        </section>
                    )}

                    <section>
                        <h2 className="text-lg font-semibold">Isi iklan</h2>
                        {vacancy.ad_text ? (
                            <p className="mt-2 whitespace-pre-line rounded-md border border-slate-200 bg-white p-4 text-sm leading-relaxed text-slate-800">
                                {vacancy.ad_text}
                            </p>
                        ) : (
                            <p className="mt-2 text-sm text-slate-600">Isi iklan belum terbaca. Buka link aslinya.</p>
                        )}
                    </section>
                </div>

                <aside className="space-y-6">
                    <section className="rounded-lg border border-slate-200 bg-white p-4">
                        <h2 className="font-semibold">Fakta lowongan</h2>
                        <dl className="mt-2 space-y-2 text-sm">
                            {factRows(vacancy).map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-xs text-slate-500">{label}</dt>
                                    <dd className="text-slate-800">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>

                    <form onSubmit={submit} className="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                        <h2 className="font-semibold">Perbaiki nama</h2>
                        <Field label="Perusahaan *" error={form.errors.company}>
                            <input className={inputClass} value={form.data.company} onChange={(e) => form.setData('company', e.target.value)} />
                        </Field>
                        <Field label="Posisi *" error={form.errors.position}>
                            <input className={inputClass} value={form.data.position} onChange={(e) => form.setData('position', e.target.value)} />
                        </Field>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-50"
                        >
                            Simpan
                        </button>
                    </form>
                </aside>
            </div>
        </AppLayout>
    );
}
