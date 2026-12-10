import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import {
    badgeBase,
    formatDate,
    inputClass,
    statusBadgeClass,
    type ApplicationDetail,
    type FormAnswer,
    type StatusOption,
    type StatusValue,
} from '../../applications';
import { copyText } from '../../clipboard';
import Field from '../../components/Field';
import AppLayout from '../../layouts/AppLayout';

type Props = {
    application: ApplicationDetail;
    statuses: StatusOption[];
    today: string;
};

const FORMAT_LABEL = { id: 'Indonesia', en: 'Inggris' } as const;

const cardClass = 'rounded-lg border border-slate-200 bg-white p-5';
const primaryButton = 'rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60';

/** Versi teks yang disalin dari form cover letter. Menyalin di sini tidak mencatat ulang lamaran. */
function PlainLetter({ letter, separated }: { letter: NonNullable<ApplicationDetail['plain_letter']>; separated: boolean }) {
    const [copyState, setCopyState] = useState<'idle' | 'copied' | 'failed'>('idle');

    async function copy() {
        setCopyState((await copyText(letter.text)) ? 'copied' : 'failed');
        window.setTimeout(() => setCopyState('idle'), 2000);
    }

    return (
        <div className={`mt-2 space-y-1 text-sm text-slate-700 ${separated ? 'border-t border-slate-200 pt-3' : ''}`}>
            <p className="font-medium">Versi teks untuk kolom isian</p>
            {letter.format && <p>Format: {FORMAT_LABEL[letter.format]}</p>}
            {letter.saved_on && <p className="text-slate-500">Disimpan {formatDate(letter.saved_on)}</p>}
            <textarea readOnly value={letter.text} className="mt-1 h-40 w-full rounded-md border border-slate-300 bg-slate-50 p-2 text-xs leading-relaxed" />
            <div className="flex items-center gap-3">
                <button type="button" onClick={copy} className="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                    Salin
                </button>
                {copyState === 'copied' && <span className="text-xs text-teal-700">Tersalin</span>}
                {copyState === 'failed' && <span className="text-xs text-red-700">Gagal menyalin</span>}
            </div>
        </div>
    );
}

export default function Show({ application, statuses, today }: Props) {
    const details = useForm({
        company: application.company,
        position: application.position,
        source: application.source ?? '',
        job_url: application.job_url ?? '',
        applied_on: application.applied_on ?? '',
        notes: application.notes ?? '',
        form_answers: application.form_answers,
    });
    const errors = details.errors as Record<string, string | undefined>;

    // Mengubah status ke Dilamar mengisi tanggal dilamar di server; samakan form supaya Simpan tidak menghapusnya.
    useEffect(() => {
        details.setData('applied_on', application.applied_on ?? '');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [application.applied_on]);

    const statusForm = useForm({ status: application.status as StatusValue, happened_on: today, note: '' });

    function saveDetails(e: FormEvent) {
        e.preventDefault();
        details.put(`/lamaran/${application.id}`, { preserveScroll: true });
    }

    function changeStatus(e: FormEvent) {
        e.preventDefault();
        statusForm.post(`/lamaran/${application.id}/status`, {
            preserveScroll: true,
            onSuccess: () => statusForm.setData('note', ''),
        });
    }

    function setAnswer(index: number, field: keyof FormAnswer, value: string) {
        details.setData(
            'form_answers',
            details.data.form_answers.map((row, i) => (i === index ? { ...row, [field]: value } : row)),
        );
    }

    function removeEvent(eventId: number) {
        if (!window.confirm('Hapus baris riwayat ini? Status kembali ke baris yang dicatat sebelumnya.')) return;
        router.delete(`/lamaran/${application.id}/riwayat/${eventId}`, { preserveScroll: true });
    }

    function destroy() {
        if (!window.confirm('Hapus lamaran ini beserta riwayatnya?')) return;
        router.delete(`/lamaran/${application.id}`);
    }

    return (
        <AppLayout>
            <Head title={`${application.company} · ${application.position}`} />
            <Link href="/lamaran" className="text-sm text-teal-700 hover:underline">
                ← Kembali ke Lamaran
            </Link>
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold">
                    {application.company} · {application.position}
                </h1>
                <span className={`${badgeBase} ${statusBadgeClass[application.status]}`}>{application.status_label}</span>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <form onSubmit={saveDetails} className={`${cardClass} space-y-4 lg:col-span-2`}>
                    <h2 className="text-lg font-semibold">Data lamaran</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Perusahaan *" error={errors.company}>
                            <input className={inputClass} value={details.data.company} onChange={(e) => details.setData('company', e.target.value)} />
                        </Field>
                        <Field label="Posisi *" error={errors.position}>
                            <input className={inputClass} value={details.data.position} onChange={(e) => details.setData('position', e.target.value)} />
                        </Field>
                        <Field label="Sumber lowongan" error={errors.source}>
                            <input className={inputClass} value={details.data.source} onChange={(e) => details.setData('source', e.target.value)} />
                        </Field>
                        <Field label="Tanggal dilamar" error={errors.applied_on}>
                            <input
                                type="date"
                                className={inputClass}
                                value={details.data.applied_on}
                                onChange={(e) => details.setData('applied_on', e.target.value)}
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Link lowongan" error={errors.job_url}>
                                <input
                                    type="url"
                                    className={inputClass}
                                    value={details.data.job_url}
                                    onChange={(e) => details.setData('job_url', e.target.value)}
                                    placeholder="https://"
                                />
                            </Field>
                            {application.job_url && (
                                <a
                                    href={application.job_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="mt-1 inline-block text-xs text-teal-700 hover:underline"
                                >
                                    Buka lowongan ↗
                                </a>
                            )}
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Catatan" error={errors.notes}>
                                <textarea
                                    className={`${inputClass} h-24`}
                                    value={details.data.notes}
                                    onChange={(e) => details.setData('notes', e.target.value)}
                                />
                            </Field>
                        </div>
                    </div>

                    <div>
                        <h3 className="text-sm font-semibold text-slate-800">Jawaban penting di form</h3>
                        <p className="text-xs text-slate-500">Mis. gaji yang diminta, supaya jawaban saat wawancara konsisten.</p>
                        {errors.form_answers && <p className="mt-1 text-xs text-red-700">{errors.form_answers}</p>}
                        <div className="mt-2 space-y-2">
                            {details.data.form_answers.map((row, i) => (
                                <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1.5fr_auto]">
                                    <div>
                                        <input
                                            className={inputClass}
                                            value={row.question}
                                            onChange={(e) => setAnswer(i, 'question', e.target.value)}
                                            placeholder="Pertanyaan"
                                            aria-label={`Pertanyaan ${i + 1}`}
                                        />
                                        {errors[`form_answers.${i}.question`] && (
                                            <span className="mt-1 block text-xs text-red-700">{errors[`form_answers.${i}.question`]}</span>
                                        )}
                                    </div>
                                    <div>
                                        <textarea
                                            className={`${inputClass} h-10 min-h-10`}
                                            value={row.answer}
                                            onChange={(e) => setAnswer(i, 'answer', e.target.value)}
                                            placeholder="Jawaban"
                                            aria-label={`Jawaban ${i + 1}`}
                                        />
                                        {errors[`form_answers.${i}.answer`] && (
                                            <span className="mt-1 block text-xs text-red-700">{errors[`form_answers.${i}.answer`]}</span>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => details.setData('form_answers', details.data.form_answers.filter((_, j) => j !== i))}
                                        className="mt-1 self-start rounded-md px-2 py-1.5 text-sm text-slate-500 hover:bg-red-50 hover:text-red-700"
                                        aria-label={`Hapus jawaban ${i + 1}`}
                                    >
                                        Hapus
                                    </button>
                                </div>
                            ))}
                        </div>
                        <button
                            type="button"
                            onClick={() => details.setData('form_answers', [...details.data.form_answers, { question: '', answer: '' }])}
                            className="mt-2 rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:border-teal-600 hover:text-teal-700"
                        >
                            Tambah jawaban
                        </button>
                    </div>

                    <button type="submit" disabled={details.processing} className={primaryButton}>
                        {details.processing ? 'Menyimpan…' : 'Simpan'}
                    </button>
                </form>

                <div className="space-y-6">
                    <section className={cardClass}>
                        <h2 className="text-lg font-semibold">Status</h2>
                        <form onSubmit={changeStatus} className="mt-3 space-y-3">
                            <Field label="Status baru" error={statusForm.errors.status}>
                                <select
                                    className={inputClass}
                                    value={statusForm.data.status}
                                    onChange={(e) => statusForm.setData('status', e.target.value as StatusValue)}
                                >
                                    {statuses.map((s) => (
                                        <option key={s.value} value={s.value}>
                                            {s.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Tanggal" error={statusForm.errors.happened_on}>
                                <input
                                    type="date"
                                    className={inputClass}
                                    value={statusForm.data.happened_on}
                                    onChange={(e) => statusForm.setData('happened_on', e.target.value)}
                                />
                            </Field>
                            <Field label="Catatan (opsional)" error={statusForm.errors.note}>
                                <input className={inputClass} value={statusForm.data.note} onChange={(e) => statusForm.setData('note', e.target.value)} />
                            </Field>
                            <button type="submit" disabled={statusForm.processing} className={primaryButton}>
                                Ubah status
                            </button>
                        </form>

                        <h3 className="mt-5 text-sm font-semibold text-slate-800">Riwayat</h3>
                        <ol className="mt-2 space-y-2 border-l border-slate-200 pl-4">
                            {application.events.map((event) => (
                                <li key={event.id} className="text-sm">
                                    <span className={`${badgeBase} ${statusBadgeClass[event.status]}`}>{event.status_label}</span>{' '}
                                    <span className="text-slate-600">
                                        {formatDate(event.happened_on)}
                                        {event.happened_on > today && ' (dijadwalkan)'}
                                    </span>
                                    {application.events.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() => removeEvent(event.id)}
                                            className="ml-1 text-xs text-slate-400 hover:text-red-700"
                                            aria-label={`Hapus baris riwayat ${event.status_label} ${formatDate(event.happened_on)}`}
                                        >
                                            Hapus
                                        </button>
                                    )}
                                    {event.note && <p className="mt-0.5 whitespace-pre-line text-slate-700">{event.note}</p>}
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section className={cardClass}>
                        <h2 className="text-lg font-semibold">Surat</h2>
                        {application.letter && (
                            <div className="mt-2 space-y-1 text-sm text-slate-700">
                                {application.letter.format && <p>Format: {FORMAT_LABEL[application.letter.format]}</p>}
                                {application.letter.filename && <p className="break-all">{application.letter.filename}</p>}
                                {application.letter.saved_on && <p className="text-slate-500">Disimpan {formatDate(application.letter.saved_on)}</p>}
                                <a
                                    href={`/lamaran/${application.id}/surat`}
                                    className="mt-2 inline-block rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700"
                                >
                                    Unduh surat
                                </a>
                            </div>
                        )}
                        {application.plain_letter && <PlainLetter letter={application.plain_letter} separated={application.letter !== null} />}
                        {!application.letter && !application.plain_letter && (
                            <p className="mt-2 text-sm text-slate-600">Belum ada surat untuk lamaran ini.</p>
                        )}
                    </section>
                </div>
            </div>

            <div className="mt-8 border-t border-slate-200 pt-4">
                <button
                    type="button"
                    onClick={destroy}
                    className="rounded-md border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50"
                >
                    Hapus lamaran
                </button>
            </div>
        </AppLayout>
    );
}
