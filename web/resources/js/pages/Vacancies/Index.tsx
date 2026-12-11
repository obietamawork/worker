import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { badgeBase, statusBadgeClass } from '../../applications';
import { csrfToken, downloadPdf } from '../../csrf';
import AppLayout from '../../layouts/AppLayout';
import {
    aiHint,
    aiMark,
    checkChip,
    sourceLabel,
    STUCK_MESSAGE,
    vacancyHeading,
    type Run,
    type RunKind,
    type VacancyRow,
    type VacancyTab,
} from '../../vacancies';

type Props = {
    tab: VacancyTab;
    vacancies: VacancyRow[];
    counts: Record<VacancyTab, number>;
    profileReady: boolean;
    runs: Record<RunKind, Run | null>;
    ai: { enabled: boolean; key_present: boolean; estimate: string };
    cost: { today: number; month: number };
    analysis: { pending: number; estimate: string };
};

const TABS: { value: VacancyTab; label: string }[] = [
    { value: 'layak', label: 'Layak' },
    { value: 'tidak', label: 'Tidak memenuhi' },
    { value: 'sembunyi', label: 'Disembunyikan' },
];

const RUN_LABEL: Record<RunKind, string> = { pantauan: 'Cek pantauan', ai: 'Cari dengan AI', analisis: 'Analisis AI' };

type Suggestion = { domain: string; url: string };

const isActive = (run: Run | null) => run !== null && (run.status === 'queued' || run.status === 'running');

const usd = (value: number) => `US$${value.toFixed(4)}`;

function RunLine({ kind, run }: { kind: RunKind; run: Run | null }) {
    if (run === null) return null;

    let text = run.message ?? '';
    let className = 'text-slate-600';
    if (run.stuck) {
        text = STUCK_MESSAGE;
        className = 'text-amber-800';
    } else if (isActive(run)) {
        text = 'Sedang berjalan…';
        className = 'text-sky-800';
    } else if (run.status === 'failed') {
        className = 'text-red-700';
    }

    return (
        <p className={`text-sm ${className}`}>
            <span className="font-medium text-slate-700">{RUN_LABEL[kind]}:</span> {text}
        </p>
    );
}

function hide(v: VacancyRow) {
    const reason = window.prompt('Alasan menyembunyikan lowongan ini?', 'Tidak tertarik');
    if (reason === null || reason.trim() === '') return;

    router.post(`/lowongan/${v.id}/sembunyikan`, { reason: reason.trim() }, { preserveScroll: true });
}

const actionClass = 'rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50';

/**
 * 📄 Surat sekali klik: PDF langsung diunduh kalau tidak ada peringatan sama sekali;
 * kalau ada, alasannya ditampilkan lalu form Buat Cover Letter dibuka dengan isian dari lowongan.
 */
async function quickLetter(v: VacancyRow): Promise<void> {
    const response = await fetch(`/lowongan/${v.id}/surat`, {
        method: 'POST',
        headers: { Accept: 'application/pdf, application/json', 'X-CSRF-TOKEN': csrfToken() },
    });

    if (!response.ok) {
        window.alert(`Surat gagal dibuat (HTTP ${response.status}). Coba buka form surat.`);

        return;
    }

    if ((response.headers.get('Content-Type') ?? '').includes('application/pdf')) {
        await downloadPdf(response, 'Surat_Lamaran.pdf');
        router.reload({ only: ['vacancies', 'counts'] });

        return;
    }

    const data = (await response.json()) as { open: string; reason: string | null };
    if (data.reason) window.alert(data.reason);
    router.visit(data.open);
}

function VacancyCard({ v, tab }: { v: VacancyRow; tab: VacancyTab }) {
    const heading = vacancyHeading(v);
    const [busy, setBusy] = useState(false);
    const named = Boolean(v.company && v.position);
    const canMarkApplied = v.application === null || v.application.status === 'disiapkan';

    const letter = async () => {
        setBusy(true);
        try {
            await quickLetter(v);
        } catch {
            window.alert('Surat gagal dibuat. Periksa koneksi ke aplikasi lalu coba lagi.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <li className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-start gap-x-4 gap-y-2">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                        {v.days_left !== null && (
                            <span className={v.days_left <= 3 ? 'font-semibold text-red-700' : 'text-slate-600'}>⏰ {v.days_left} hari</span>
                        )}
                        <span className={`${badgeBase} ${v.source === 'ai' ? 'bg-violet-100 text-violet-800' : 'bg-teal-100 text-teal-800'}`}>
                            {sourceLabel(v.source)}
                        </span>
                        <span>{v.domain}</span>
                        {v.application && (
                            <span className={`${badgeBase} ${statusBadgeClass[v.application.status]}`}>{v.application.status_label}</span>
                        )}
                    </div>

                    <Link href={`/lowongan/${v.id}`} className="mt-1 block font-medium text-slate-900 hover:underline">
                        {heading.text}
                    </Link>
                    {heading.incomplete && <p className="text-xs text-amber-800">Perusahaan/posisi belum terbaca.</p>}
                    {v.location && (
                        <p className="text-sm text-slate-600">
                            {v.location}
                            {aiMark('location', v.ai_fields)}
                        </p>
                    )}

                    <p className="mt-1 text-sm text-slate-700">
                        {v.salary ? `${v.salary}${aiMark('salary', v.ai_fields)}` : 'Gaji tidak dicantumkan'}
                    </p>

                    {(v.checks.length > 0 || v.score) && (
                        <div className="mt-2 flex flex-wrap gap-1">
                            {v.checks.map((c) => (
                                <span key={c.key} title={c.detail} className={`${badgeBase} ${checkChip[c.result].className}`}>
                                    {checkChip[c.result].icon} {c.label}
                                </span>
                            ))}
                            {v.score && (
                                <span title="Skor kecocokan dari analisis AI" className={`${badgeBase} bg-violet-100 text-violet-800`}>
                                    Skor: {v.score.role} {v.score.score}
                                </span>
                            )}
                        </div>
                    )}

                    {v.scam.map((s) => (
                        <p key={`${s.source}-${s.flag}`} title={s.quote} className="mt-2 text-sm font-medium text-red-700">
                            ⚠ Tanda penipuan: {s.flag}
                            {s.source === 'ai' ? ' (AI)' : ''}
                        </p>
                    ))}
                    {v.analysis?.status === 'gagal' && <p className="mt-1 text-xs text-slate-500">Analisis AI gagal: {v.analysis.error}</p>}

                    {v.bond && <p className="mt-2 text-sm text-red-700">⚠ Ikatan dinas: {v.bond}</p>}
                    {v.diploma_hold && <p className="mt-1 text-sm text-red-700">⚠ Penahanan ijazah: {v.diploma_hold}</p>}
                    {v.read_status === 'gagal' && <p className="mt-2 text-sm text-red-700">Gagal dibaca: {v.read_error}</p>}
                    {tab === 'sembunyi' && v.hidden_reason && <p className="mt-2 text-sm text-slate-500">Disembunyikan: {v.hidden_reason}</p>}
                </div>

                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <button type="button" onClick={letter} disabled={busy} title="Unduh surat lamaran (atau buka form kalau ada peringatan)" className={actionClass}>
                        {busy ? '…' : '📄 Surat'}
                    </button>
                    {canMarkApplied && (
                        <button
                            type="button"
                            disabled={!named}
                            title={named ? 'Catat lowongan ini sebagai Dilamar' : 'Perbaiki nama perusahaan dan posisi dulu di halaman Detail'}
                            onClick={() => router.post(`/lowongan/${v.id}/dilamar`, {}, { preserveScroll: true })}
                            className={actionClass}
                        >
                            ✓ Dilamar
                        </button>
                    )}
                    <Link href={`/cover-letter?lowongan=${v.id}`} title="Buka form surat dengan isian dari lowongan ini" className={actionClass}>
                        ✎ Form
                    </Link>
                    <a href={v.url} target="_blank" rel="noopener noreferrer" className={actionClass}>
                        ↗ Link
                    </a>
                    <Link href={`/lowongan/${v.id}`} className={actionClass}>
                        Detail
                    </Link>
                    {tab === 'sembunyi' ? (
                        v.hidden_reason !== 'Batas waktu lewat' && (
                            <button
                                type="button"
                                onClick={() => router.post(`/lowongan/${v.id}/tampilkan`, {}, { preserveScroll: true })}
                                className="rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50"
                            >
                                Tampilkan
                            </button>
                        )
                    ) : (
                        <button
                            type="button"
                            onClick={() => hide(v)}
                            className="rounded-md border border-slate-300 px-3 py-1.5 text-slate-600 hover:bg-slate-50"
                        >
                            Sembunyikan
                        </button>
                    )}
                </div>
            </div>
        </li>
    );
}

export default function Index({ tab, vacancies, counts, profileReady, runs, ai, cost, analysis }: Props) {
    const running = isActive(runs.pantauan) || isActive(runs.ai) || isActive(runs.analisis);
    const { start, stop } = usePoll(3000, { only: ['runs', 'vacancies', 'counts', 'cost', 'analysis'] }, { autoStart: false });

    useEffect(() => {
        if (running) start();
        else stop();
    }, [running, start, stop]);

    const suggestions = isActive(runs.ai) ? [] : ((runs.ai?.summary?.suggestions as Suggestion[] | undefined) ?? []);
    const aiReady = ai.enabled && ai.key_present;
    const hint = aiHint(ai);
    const analysisHint = hint ?? (analysis.pending === 0 ? 'Semua lowongan yang terlihat dan terbaca sudah dianalisis.' : undefined);

    const visitTab = (value: VacancyTab) =>
        router.get('/lowongan', value === 'layak' ? {} : { tab: value }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AppLayout>
            <Head title="Lowongan" />
            <div className="flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold">Lowongan</h1>
                <div className="ml-auto flex flex-wrap gap-2">
                    <button
                        type="button"
                        disabled={isActive(runs.pantauan)}
                        onClick={() => router.post('/lowongan/cek-pantauan', {}, { preserveScroll: true })}
                        className="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Cek perusahaan pantauan
                    </button>
                    <button
                        type="button"
                        disabled={!aiReady || isActive(runs.ai)}
                        title={hint}
                        onClick={() => router.post('/lowongan/cari-ai', {}, { preserveScroll: true })}
                        className="rounded-md border border-violet-300 bg-violet-50 px-4 py-2 text-sm font-semibold text-violet-800 hover:bg-violet-100 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Cari dengan AI ({ai.estimate})
                    </button>
                    <button
                        type="button"
                        disabled={!aiReady || analysis.pending === 0 || isActive(runs.analisis)}
                        title={analysisHint}
                        onClick={() => router.post('/lowongan/analisis', {}, { preserveScroll: true })}
                        className="rounded-md border border-violet-300 bg-white px-4 py-2 text-sm font-semibold text-violet-800 hover:bg-violet-50 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Analisis AI ({analysis.pending} lowongan, {analysis.estimate})
                    </button>
                </div>
            </div>

            <p className="mt-2 text-xs text-slate-500">
                Biaya AI hari ini {usd(cost.today)} · bulan ini {usd(cost.month)}
            </p>
            {!aiReady && hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}

            {(runs.pantauan || runs.ai || runs.analisis) && (
                <div className="mt-3 space-y-1 rounded-md border border-slate-200 bg-white px-4 py-3">
                    <RunLine kind="pantauan" run={runs.pantauan} />
                    <RunLine kind="ai" run={runs.ai} />
                    <RunLine kind="analisis" run={runs.analisis} />
                    {suggestions.length > 0 && (
                        <p className="flex flex-wrap items-center gap-2 pt-1 text-sm text-slate-600">
                            <span>Pantau gratis untuk berikutnya:</span>
                            {suggestions.map((s) => (
                                <Link
                                    key={s.domain}
                                    href={`/pengaturan?pantau=${encodeURIComponent(s.url)}#pantauan`}
                                    className="rounded-full bg-teal-50 px-2.5 py-0.5 text-xs font-medium text-teal-800 hover:bg-teal-100"
                                >
                                    Pantau {s.domain}
                                </Link>
                            ))}
                        </p>
                    )}
                </div>
            )}

            {!profileReady && (
                <p className="mt-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Dokumen profil belum diimpor, jadi syarat lowongan belum bisa dicek. Buka Pengaturan → Impor dokumen.
                </p>
            )}

            <div className="mt-4 flex flex-wrap gap-1 border-b border-slate-200">
                {TABS.map((t) => (
                    <button
                        key={t.value}
                        type="button"
                        onClick={() => visitTab(t.value)}
                        className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${
                            t.value === tab ? 'border-teal-700 text-teal-800' : 'border-transparent text-slate-600 hover:text-slate-900'
                        }`}
                    >
                        {t.label} <span className="text-xs text-slate-500">{counts[t.value]}</span>
                    </button>
                ))}
            </div>

            {vacancies.length === 0 ? (
                <p className="mt-6 rounded-md border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-600">
                    Belum ada lowongan. Tambahkan perusahaan pantauan di Pengaturan, atau nyalakan mode AI.
                </p>
            ) : (
                <ul className="mt-4 space-y-3">
                    {vacancies.map((v) => (
                        <VacancyCard key={v.id} v={v} tab={tab} />
                    ))}
                </ul>
            )}
        </AppLayout>
    );
}
