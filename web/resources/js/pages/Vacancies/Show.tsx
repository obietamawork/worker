import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { useEffect, type FormEvent } from 'react';
import { badgeBase, formatDate, inputClass, statusBadgeClass } from '../../applications';
import Field from '../../components/Field';
import AppLayout from '../../layouts/AppLayout';
import {
    aiHint,
    aiMark,
    checkChip,
    gradYearsText,
    sourceLabel,
    vacancyHeading,
    type AiField,
    type AiStatus,
    type VacancyDetail,
} from '../../vacancies';

type AnalysisRun = { status: string; message: string | null };

type Props = { vacancy: VacancyDetail; analysing: boolean; ai: AiStatus; analysis_run: AnalysisRun | null };

function factRows(v: VacancyDetail): [string, string][] {
    const f = v.facts ?? {};
    const mark = (field: AiField, value: string | null) => (value ? value + aiMark(field, v.ai_fields) : null);
    const experience = f.experience_min != null ? (f.experience_min === 0 ? 'Lulusan baru diterima' : `${f.experience_min} tahun`) : null;
    const rows: [string, string | null][] = [
        ['Lokasi', mark('location', v.location)],
        ['Jenis pekerjaan', v.employment_type],
        ['Gaji', mark('salary', v.salary) ?? 'Tidak dicantumkan'],
        ['Batas waktu', mark('deadline', v.deadline ? formatDate(v.deadline) : null)],
        ['Diunggah', v.posted_on ? formatDate(v.posted_on) : null],
        ['IPK minimal', mark('ipk_min', f.ipk_min != null ? f.ipk_min.toFixed(2).replace('.', ',') : null)],
        ['Usia maksimal', mark('age_max', f.age_max != null ? `${f.age_max} tahun` : null)],
        ['Pengalaman minimal', mark('experience_min', experience)],
        ['Tahun lulus', mark('grad_years', f.grad_years ? gradYearsText(f.grad_years) : null)],
        ['Jurusan', f.majors ?? null],
    ];

    return rows.filter((row): row is [string, string] => row[1] !== null && row[1] !== '');
}

/** Bagian Analisis AI di Detail: hasil, galat, atau tombol untuk menjalankannya (rancangan Plan 5 4.5). */
function AnalysisPanel({ vacancy, analysing, ai, analysis_run: run }: Props) {
    const a = vacancy.analysis;
    const hint = aiHint(ai) ?? (vacancy.ad_text ? undefined : 'Isi iklan belum terbaca, jadi tidak bisa dianalisis.');
    const label = a === null ? 'Analisis AI' : a.status === 'gagal' ? 'Coba lagi' : 'Analisis ulang';

    return (
        <section className="space-y-3 rounded-lg border border-violet-200 bg-white p-4">
            <h2 className="font-semibold">Analisis AI</h2>

            {analysing ? (
                <p className="text-sm text-sky-800">Sedang dianalisis…</p>
            ) : a === null ? (
                <p className="text-sm text-slate-600">
                    Belum dianalisis. Satu panggilan AI (±US$0,0003) melengkapi fakta, menilai jurusan, mencari tanda penipuan, memberi skor, dan menulis
                    kalimat perusahaan.
                </p>
            ) : a.status === 'gagal' ? (
                <p className="text-sm text-red-700">Gagal: {a.error}</p>
            ) : (
                <div className="space-y-3 text-sm">
                    {vacancy.score && (
                        <div>
                            <span className={`${badgeBase} bg-violet-100 text-violet-800`}>
                                Skor: {vacancy.score.role} {vacancy.score.score}
                            </span>
                            {a.score_reason && <p className="mt-1 text-slate-700">{a.score_reason}</p>}
                        </div>
                    )}
                    {a.company_fact ? (
                        <div>
                            <p className="text-xs text-slate-500">Fakta perusahaan dari iklan</p>
                            <p className="text-slate-800">“{a.company_fact}”</p>
                        </div>
                    ) : (
                        <p className="text-xs text-slate-500">Iklan tidak memuat fakta perusahaan yang bisa dikutip, jadi tidak ada kalimat perusahaan.</p>
                    )}
                    {(a.sentence_id || a.sentence_en) && (
                        <div className="space-y-1">
                            <p className="text-xs text-slate-500">Kalimat perusahaan untuk surat (periksa sebelum dipakai)</p>
                            {a.sentence_id && <p className="text-slate-800">ID: {a.sentence_id}</p>}
                            {a.sentence_en && <p className="text-slate-800">EN: {a.sentence_en}</p>}
                        </div>
                    )}
                    <p className="text-xs text-slate-500">
                        {a.model} · US${a.cost.toFixed(4)}
                        {a.created_at ? ` · ${formatDate(a.created_at)}` : ''}
                    </p>
                </div>
            )}

            {!analysing && run?.message && (
                <p className={`text-xs ${run.status === 'failed' ? 'text-red-700' : 'text-slate-600'}`}>Proses terakhir: {run.message}</p>
            )}

            <button
                type="button"
                disabled={hint !== undefined || analysing}
                title={hint}
                onClick={() => router.post(`/lowongan/${vacancy.id}/analisis`, {}, { preserveScroll: true })}
                className="rounded-md border border-violet-300 bg-violet-50 px-4 py-2 text-sm font-semibold text-violet-800 hover:bg-violet-100 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {label}
            </button>
            {hint && <p className="text-xs text-slate-500">{hint}</p>}
        </section>
    );
}

export default function Show({ vacancy, analysing, ai, analysis_run }: Props) {
    const heading = vacancyHeading(vacancy);
    const { start, stop } = usePoll(3000, { only: ['vacancy', 'analysing', 'analysis_run'] }, { autoStart: false });

    useEffect(() => {
        if (analysing) start();
        else stop();
    }, [analysing, start, stop]);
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

                    {(vacancy.bond || vacancy.diploma_hold || vacancy.scam.length > 0) && (
                        <section className="space-y-1">
                            {vacancy.scam.map((s) => (
                                <p key={`${s.source}-${s.flag}`} className="text-sm text-red-700">
                                    <span className="font-semibold">
                                        ⚠ Tanda penipuan{s.source === 'ai' ? ' (AI)' : ''}: {s.flag}
                                    </span>{' '}
                                    — “{s.quote}”
                                </p>
                            ))}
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
                    <AnalysisPanel vacancy={vacancy} analysing={analysing} ai={ai} analysis_run={analysis_run} />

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
