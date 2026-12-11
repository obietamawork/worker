import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { inputClass } from '../../applications';
import Field from '../../components/Field';
import AppLayout from '../../layouts/AppLayout';

type Engine = { value: string; label: string; price: string };

type Keyword = { id: number; query: string; active: boolean; last_used_on: string | null };

type Watched = { id: number; url: string; company: string | null; active: boolean; last_checked_at: string | null; last_result: string | null };

type Props = {
    importedAt: string | null;
    profilePath: string;
    ai: {
        enabled: boolean;
        model: string;
        engine: string;
        per_run: number;
        per_day: number;
        blocked_domains: string;
        analysis_model: string;
        analysis_per_run: number;
        analysis_per_day: number;
        key_present: boolean;
        engines: Engine[];
        cost: { today: number; month: number };
    };
    keywords: Keyword[];
    watched: Watched[];
    prefillWatch: string | null;
};

const sectionClass = 'mt-6 max-w-3xl rounded-lg border border-slate-200 bg-white p-5';
const primaryButton = 'rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60';
const smallButton = 'rounded-md border border-slate-300 px-2.5 py-1 text-xs text-slate-700 hover:bg-slate-50';

/** Galat validasi dari router.put/delete (bukan useForm) ditampilkan sebagai satu pesan. */
const alertErrors = (errors: Record<string, string>) => window.alert(Object.values(errors).join('\n'));

function KeywordRow({ keyword }: { keyword: Keyword }) {
    const [editing, setEditing] = useState(false);
    const [query, setQuery] = useState(keyword.query);

    const save = (values: { query: string; active: boolean }) =>
        router.put(`/pengaturan/kata-kunci/${keyword.id}`, values, {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
            onError: alertErrors,
        });

    return (
        <li className="flex flex-wrap items-center gap-2 py-2 text-sm">
            <input
                type="checkbox"
                checked={keyword.active}
                onChange={(e) => save({ query: keyword.query, active: e.target.checked })}
                aria-label={`Aktifkan kata kunci ${keyword.query}`}
            />
            {editing ? (
                <>
                    <input className={`${inputClass} mt-0 max-w-md flex-1`} value={query} onChange={(e) => setQuery(e.target.value)} />
                    <button type="button" className={smallButton} onClick={() => save({ query, active: keyword.active })}>
                        Simpan
                    </button>
                    <button
                        type="button"
                        className={smallButton}
                        onClick={() => {
                            setQuery(keyword.query);
                            setEditing(false);
                        }}
                    >
                        Batal
                    </button>
                </>
            ) : (
                <>
                    <span className={`flex-1 ${keyword.active ? 'text-slate-800' : 'text-slate-400 line-through'}`}>{keyword.query}</span>
                    <span className="text-xs text-slate-500">{keyword.last_used_on ? `dipakai ${keyword.last_used_on}` : 'belum dipakai'}</span>
                    <button type="button" className={smallButton} onClick={() => setEditing(true)}>
                        Ubah
                    </button>
                    <button
                        type="button"
                        className={`${smallButton} text-red-700`}
                        onClick={() => window.confirm(`Hapus kata kunci "${keyword.query}"?`) && router.delete(`/pengaturan/kata-kunci/${keyword.id}`, { preserveScroll: true })}
                    >
                        Hapus
                    </button>
                </>
            )}
        </li>
    );
}

function WatchedRow({ page }: { page: Watched }) {
    const toggle = (active: boolean) =>
        router.put(`/pengaturan/pantauan/${page.id}`, { url: page.url, company: page.company ?? '', active }, { preserveScroll: true, onError: alertErrors });

    return (
        <li className="py-2 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <input type="checkbox" checked={page.active} onChange={(e) => toggle(e.target.checked)} aria-label={`Aktifkan pantauan ${page.url}`} />
                <span className={`font-medium ${page.active ? 'text-slate-900' : 'text-slate-400'}`}>{page.company ?? 'Tanpa nama'}</span>
                <a href={page.url} target="_blank" rel="noopener noreferrer" className="break-all text-teal-700 hover:underline">
                    {page.url}
                </a>
                <button
                    type="button"
                    className={`${smallButton} ml-auto text-red-700`}
                    onClick={() =>
                        window.confirm('Hapus perusahaan pantauan ini? Lowongan yang sudah ditemukan tetap ada.') &&
                        router.delete(`/pengaturan/pantauan/${page.id}`, { preserveScroll: true })
                    }
                >
                    Hapus
                </button>
            </div>
            <p className="mt-1 text-xs text-slate-500">
                {page.last_checked_at ? `Dicek ${page.last_checked_at}: ${page.last_result ?? ''}` : 'Belum pernah dicek.'}
            </p>
        </li>
    );
}

export default function SettingsIndex({ importedAt, profilePath, ai, keywords, watched, prefillWatch }: Props) {
    const [busy, setBusy] = useState(false);

    // Mode AI dan daftar blokir disimpan lewat satu form, supaya menyimpan salah satunya tidak mengosongkan yang lain.
    const aiForm = useForm({
        enabled: ai.enabled,
        model: ai.model,
        engine: ai.engine,
        per_run: ai.per_run,
        per_day: ai.per_day,
        blocked_domains: ai.blocked_domains,
        analysis_model: ai.analysis_model,
        analysis_per_run: ai.analysis_per_run,
        analysis_per_day: ai.analysis_per_day,
    });
    const keywordForm = useForm({ query: '' });
    const watchForm = useForm({ url: prefillWatch ?? '', company: '' });

    function reimport() {
        router.post('/pengaturan/impor', {}, {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    }

    const saveAi = (e: FormEvent) => {
        e.preventDefault();
        aiForm.put('/pengaturan/ai', { preserveScroll: true });
    };

    const addKeyword = (e: FormEvent) => {
        e.preventDefault();
        keywordForm.post('/pengaturan/kata-kunci', { preserveScroll: true, onSuccess: () => keywordForm.reset() });
    };

    const addWatched = (e: FormEvent) => {
        e.preventDefault();
        // Dikosongkan, bukan reset(): nilai awal form bisa berisi link usulan dari halaman Lowongan.
        watchForm.post('/pengaturan/pantauan', { preserveScroll: true, onSuccess: () => watchForm.setData({ url: '', company: '' }) });
    };

    return (
        <AppLayout>
            <Head title="Pengaturan" />
            <h1 className="text-2xl font-semibold">Pengaturan</h1>

            <section className={sectionClass}>
                <h2 className="text-lg font-semibold">Dokumen profil</h2>
                <p className="mt-1 text-sm text-slate-600">
                    Cover letter dan bank jawaban dibuat dari CoverLetter.md, DataPribadi.md, dan BankJawaban.md. Setelah mengubah file itu, impor ulang di sini.
                </p>

                <dl className="mt-4 grid grid-cols-[10rem_1fr] gap-y-2 text-sm">
                    <dt className="text-slate-500">Folder</dt>
                    <dd className="font-mono">{profilePath}</dd>
                    <dt className="text-slate-500">Impor terakhir</dt>
                    <dd>{importedAt ?? <span className="text-amber-700">Belum pernah diimpor</span>}</dd>
                </dl>

                <button type="button" onClick={reimport} disabled={busy} className={`mt-5 ${primaryButton}`}>
                    {busy ? 'Mengimpor…' : 'Impor ulang dokumen'}
                </button>
            </section>

            <form id="mode-ai" onSubmit={saveAi} className={sectionClass}>
                <h2 className="text-lg font-semibold">Mode AI (opsi lanjutan)</h2>
                <p className="mt-1 text-sm text-slate-600">
                    AI hanya dipakai untuk mencari link lowongan baru lewat OpenRouter. Halaman lowongan dibaca tanpa AI, dan link yang pernah dilihat tidak
                    dicari atau dibuka lagi.
                </p>
                <p className={`mt-2 text-sm ${ai.key_present ? 'text-emerald-700' : 'text-amber-700'}`}>
                    {ai.key_present ? 'API key terisi' : 'API key belum diisi di web/.env'}
                </p>

                <label className="mt-4 flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="checkbox" checked={aiForm.data.enabled} onChange={(e) => aiForm.setData('enabled', e.target.checked)} />
                    Nyalakan tombol "Cari dengan AI"
                </label>

                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                    <Field label="Model" error={aiForm.errors.model}>
                        <input className={inputClass} value={aiForm.data.model} onChange={(e) => aiForm.setData('model', e.target.value)} />
                    </Field>
                    <Field label="Mesin pencari" error={aiForm.errors.engine}>
                        <select className={inputClass} value={aiForm.data.engine} onChange={(e) => aiForm.setData('engine', e.target.value)}>
                            {ai.engines.map((engine) => (
                                <option key={engine.value} value={engine.value}>
                                    {engine.label} · {engine.price} per pencarian
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Batas pencarian per proses (1-30)" error={aiForm.errors.per_run}>
                        <input
                            type="number"
                            min={1}
                            max={30}
                            className={inputClass}
                            value={aiForm.data.per_run}
                            onChange={(e) => aiForm.setData('per_run', Number(e.target.value))}
                        />
                    </Field>
                    <Field label="Batas pencarian per hari (1-200)" error={aiForm.errors.per_day}>
                        <input
                            type="number"
                            min={1}
                            max={200}
                            className={inputClass}
                            value={aiForm.data.per_day}
                            onChange={(e) => aiForm.setData('per_day', Number(e.target.value))}
                        />
                    </Field>
                </div>

                <h3 className="mt-5 text-sm font-semibold text-slate-800">Analisis lowongan</h3>
                <p className="mt-1 text-xs text-slate-500">
                    Satu panggilan AI per lowongan (±US$0,0003) untuk melengkapi fakta, menilai jurusan, tanda penipuan, skor, dan kalimat perusahaan.
                    Hanya berjalan saat tombol Analisis AI ditekan.
                </p>
                <div className="mt-2 grid gap-4 sm:grid-cols-3">
                    <Field label="Model analisis" error={aiForm.errors.analysis_model}>
                        <input className={inputClass} value={aiForm.data.analysis_model} onChange={(e) => aiForm.setData('analysis_model', e.target.value)} />
                    </Field>
                    <Field label="Batas analisis per proses (1-50)" error={aiForm.errors.analysis_per_run}>
                        <input
                            type="number"
                            min={1}
                            max={50}
                            className={inputClass}
                            value={aiForm.data.analysis_per_run}
                            onChange={(e) => aiForm.setData('analysis_per_run', Number(e.target.value))}
                        />
                    </Field>
                    <Field label="Batas analisis per hari (1-300)" error={aiForm.errors.analysis_per_day}>
                        <input
                            type="number"
                            min={1}
                            max={300}
                            className={inputClass}
                            value={aiForm.data.analysis_per_day}
                            onChange={(e) => aiForm.setData('analysis_per_day', Number(e.target.value))}
                        />
                    </Field>
                </div>

                <p className="mt-3 text-xs text-slate-500">
                    Biaya AI hari ini US${ai.cost.today.toFixed(4)} · bulan ini US${ai.cost.month.toFixed(4)}
                </p>

                <button type="submit" disabled={aiForm.processing} className={`mt-4 ${primaryButton}`}>
                    Simpan mode AI
                </button>
            </form>

            <section className={sectionClass}>
                <h2 className="text-lg font-semibold">Kata kunci pencarian</h2>
                <p className="mt-1 text-sm text-slate-600">
                    Mode AI memakai kata kunci aktif yang paling lama tidak dipakai. Kata kunci yang dipakai dalam 3 hari terakhir dilewati.
                </p>
                <form onSubmit={addKeyword} className="mt-3 flex flex-wrap items-start gap-2">
                    <div className="min-w-64 flex-1">
                        <input
                            className={`${inputClass} mt-0`}
                            value={keywordForm.data.query}
                            onChange={(e) => keywordForm.setData('query', e.target.value)}
                            placeholder="lowongan backend developer fresh graduate Semarang"
                            aria-label="Kata kunci baru"
                        />
                        {keywordForm.errors.query && <p className="mt-1 text-xs text-red-700">{keywordForm.errors.query}</p>}
                    </div>
                    <button type="submit" disabled={keywordForm.processing} className={primaryButton}>
                        Tambah
                    </button>
                </form>
                <ul className="mt-3 divide-y divide-slate-100">
                    {keywords.map((keyword) => (
                        <KeywordRow key={`${keyword.id}-${keyword.query}`} keyword={keyword} />
                    ))}
                </ul>
            </section>

            <section id="pantauan" className={sectionClass}>
                <h2 className="text-lg font-semibold">Perusahaan pantauan</h2>
                <p className="mt-1 text-sm text-slate-600">
                    Halaman karier yang dicek gratis lewat tombol "Cek perusahaan pantauan" di halaman Lowongan.
                </p>
                <form onSubmit={addWatched} className="mt-3 grid gap-3 sm:grid-cols-[2fr_1fr_auto] sm:items-end">
                    <Field label="Link halaman karier *" error={watchForm.errors.url}>
                        <input
                            className={inputClass}
                            value={watchForm.data.url}
                            onChange={(e) => watchForm.setData('url', e.target.value)}
                            placeholder="https://career.perusahaan.co.id/jobs"
                        />
                    </Field>
                    <Field label="Nama perusahaan" error={watchForm.errors.company}>
                        <input className={inputClass} value={watchForm.data.company} onChange={(e) => watchForm.setData('company', e.target.value)} />
                    </Field>
                    <button type="submit" disabled={watchForm.processing} className={primaryButton}>
                        Tambah
                    </button>
                </form>
                {watched.length === 0 ? (
                    <p className="mt-3 text-sm text-slate-500">Belum ada perusahaan pantauan.</p>
                ) : (
                    <ul className="mt-3 divide-y divide-slate-100">
                        {watched.map((page) => (
                            <WatchedRow key={page.id} page={page} />
                        ))}
                    </ul>
                )}
            </section>

            <form onSubmit={saveAi} className={sectionClass}>
                <h2 className="text-lg font-semibold">Daftar blokir domain</h2>
                <p className="mt-1 text-sm text-slate-600">
                    Situs yang melarang pengambilan otomatis. Tidak pernah dibuka, dan dikecualikan dari pencarian AI. Satu domain per baris.
                </p>
                <textarea
                    className={`${inputClass} h-48 font-mono`}
                    value={aiForm.data.blocked_domains}
                    onChange={(e) => aiForm.setData('blocked_domains', e.target.value)}
                    aria-label="Daftar blokir domain"
                />
                {aiForm.errors.blocked_domains && <p className="mt-1 text-xs text-red-700">{aiForm.errors.blocked_domains}</p>}
                <button type="submit" disabled={aiForm.processing} className={`mt-3 ${primaryButton}`}>
                    Simpan daftar blokir
                </button>
            </form>
        </AppLayout>
    );
}
