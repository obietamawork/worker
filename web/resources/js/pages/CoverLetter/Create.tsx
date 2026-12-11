import { Head, Link } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { copyText } from '../../clipboard';
import AppLayout from '../../layouts/AppLayout';

type Format = 'id' | 'en';
type Paragraph = { code: string; label: string };
type Tab = 'surat' | 'teks';
type CopyNote = { tone: 'ok' | 'warn' | 'error'; text: string };

/** Nilai dropdown "Tanpa kalimat motivasi", sama dengan CoverLetterPreviewRequest::WITHOUT_MOTIVATION. */
const WITHOUT_MOTIVATION = 'tanpa';

type Props = {
    profileReady: boolean;
    attachments: string[];
    paragraphs: Paragraph[];
    motivations: Paragraph[];
    defaults: { recipient: Record<Format, string> };
    /** Isian awal dari baris lowongan (?lowongan=) atau baris lamaran (?lamaran=); null kalau form dibuka biasa. */
    prefill: {
        company: string | null;
        position: string | null;
        source: string | null;
        adText: string | null;
        format: Format;
        vacancyId: number | null;
        /** Kalimat perusahaan dari analisis AI (Plan 5), dalam bahasa format surat. */
        reason: string | null;
    } | null;
};

type Preview = {
    text: string;
    paragraph: string;
    motivation: string | null;
    /** Versi teks untuk kolom isian; null kalau snapshot profil belum memuat template versi teks. */
    plain_text: string | null;
    /** Isi {alasan_tertarik}: alasan dari form lalu kalimat motivasi. */
    reason_text: string;
    warnings: string[];
    pdf_warnings: string[];
    filename: string;
    pages: number;
};

type Measure = { pages: number; warnings: string[] };

/** Isian yang dipakai untuk pratinjau yang sedang tampil; ikut dikirim saat Unduh PDF untuk mencatat lamaran. */
type LetterFor = { company: string; position: string; format: Format; source: string };

type Errors = Record<string, string[]>;

function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

const inputClass =
    'mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600';

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="block text-sm">
            <span className="font-medium text-slate-700">{label}</span>
            {children}
            {error && <span className="mt-1 block text-xs text-red-700">{error}</span>}
        </label>
    );
}

export default function CoverLetterCreate({ profileReady, attachments, paragraphs, motivations, defaults, prefill }: Props) {
    const [company, setCompany] = useState(prefill?.company ?? '');
    const [position, setPosition] = useState(prefill?.position ?? '');
    const [format, setFormat] = useState<Format>(prefill?.format ?? 'id');
    const [address, setAddress] = useState('');
    const [recipient, setRecipient] = useState('');
    const [source, setSource] = useState(prefill?.source ?? '');
    const [checked, setChecked] = useState<string[]>(attachments.filter((a) => a === 'CV'));
    const [adText, setAdText] = useState(prefill?.adText ?? '');
    const [reason, setReason] = useState(prefill?.reason ?? '');
    const [paragraph, setParagraph] = useState('');
    const [motivation, setMotivation] = useState('');

    const [preview, setPreview] = useState<Preview | null>(null);
    const [letterFor, setLetterFor] = useState<LetterFor | null>(null);
    const [text, setText] = useState('');
    const [plainText, setPlainText] = useState('');
    const [tab, setTab] = useState<Tab>('surat');
    const [copyNote, setCopyNote] = useState<CopyNote | null>(null);
    const [errors, setErrors] = useState<Errors>({});
    const [message, setMessage] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [measured, setMeasured] = useState<Measure | null>(null);
    const [measuring, setMeasuring] = useState(false);

    const edited = preview !== null && text !== preview.text;
    const editedPlain = preview !== null && preview.plain_text !== null && plainText !== preview.plain_text;

    // Setelah teks diedit, ukur ulang jumlah halaman dan karakter yang tidak bisa tampil di PDF.
    useEffect(() => {
        if (!edited || text.trim() === '') {
            setMeasured(null);
            setMeasuring(false);
            return;
        }

        setMeasuring(true);
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            try {
                const response = await fetch('/cover-letter/measure', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body: JSON.stringify({ text }),
                    signal: controller.signal,
                });
                if (response.ok) {
                    setMeasured((await response.json()) as Measure);
                }
            } catch {
                // Dibatalkan karena teks berubah lagi, atau server tidak terjangkau: biarkan hasil lama.
            } finally {
                if (!controller.signal.aborted) {
                    setMeasuring(false);
                }
            }
        }, 600);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [text, edited]);

    if (!profileReady) {
        return (
            <AppLayout>
                <Head title="Buat Cover Letter" />
                <h1 className="text-2xl font-semibold">Buat Cover Letter</h1>
                <p className="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Dokumen profil belum diimpor.{' '}
                    <Link href="/pengaturan" className="font-medium underline">
                        Buka Pengaturan
                    </Link>{' '}
                    lalu klik <strong>Impor ulang dokumen</strong>.
                </p>
            </AppLayout>
        );
    }

    function toggleAttachment(name: string) {
        // Urutan lampiran mengikuti urutan centang.
        setChecked((current) => (current.includes(name) ? current.filter((a) => a !== name) : [...current, name]));
    }

    async function runPreview(paragraphChoice = paragraph, motivationChoice = motivation) {
        setBusy(true);
        setMessage(null);

        try {
            const response = await fetch('/cover-letter/preview', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    company,
                    position,
                    format,
                    address,
                    recipient,
                    source,
                    attachments: format === 'id' ? checked : [],
                    ad_text: adText,
                    reason,
                    paragraph: paragraphChoice || null,
                    motivation: motivationChoice || null,
                }),
            });
            const body = await response.json();

            if (response.status === 422) {
                setErrors(body.errors ?? {});
                setMessage('Periksa lagi isian yang ditandai.');
                return;
            }
            if (!response.ok) {
                setErrors({});
                setMessage(body.message ?? 'Pratinjau gagal dibuat.');
                return;
            }

            setErrors({});
            setPreview(body as Preview);
            setLetterFor({ company, position, format, source });
            setText(body.text);
            setPlainText(body.plain_text ?? '');
            setCopyNote(null);
        } catch {
            setMessage('Tidak bisa menghubungi server. Pastikan aplikasi masih berjalan.');
        } finally {
            setBusy(false);
        }
    }

    // Pratinjau baru menimpa teks di kedua tab: tanyakan dulu kalau salah satunya sudah diedit.
    function confirmDiscardEdits(): boolean {
        return !(edited || editedPlain) || window.confirm('Perubahan manual di pratinjau akan hilang. Lanjutkan?');
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (confirmDiscardEdits()) {
            void runPreview();
        }
    }

    function changeParagraph(value: string) {
        if (preview && !confirmDiscardEdits()) {
            return;
        }
        setParagraph(value);
        if (preview) {
            void runPreview(value);
        }
    }

    function changeMotivation(value: string) {
        if (preview && !confirmDiscardEdits()) {
            return;
        }
        setMotivation(value);
        if (preview) {
            void runPreview(paragraph, value);
        }
    }

    /**
     * Menyalin, lalu mencatat lamaran dengan isi kotak versi teks. Pencatatan memakai isian pratinjau yang sedang tampil
     * (letterFor), bukan isian form yang mungkin sudah diubah. Gagal mencatat tidak membatalkan salinan.
     */
    async function copyAndRecord(value: string) {
        if (!letterFor) {
            return;
        }
        if (!(await copyText(value))) {
            setCopyNote({ tone: 'error', text: 'Gagal menyalin. Pilih teksnya lalu salin manual.' });
            return;
        }
        setCopyNote({ tone: 'ok', text: 'Tersalin.' });

        try {
            const response = await fetch('/cover-letter/teks', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ ...letterFor, text: plainText, vacancy_id: prefill?.vacancyId ?? null }),
            });
            setCopyNote(
                response.ok
                    ? { tone: 'ok', text: 'Tersalin. Tercatat di Lamaran sebagai Disiapkan.' }
                    : { tone: 'warn', text: 'Teks tersalin, tetapi gagal dicatat di Lamaran.' },
            );
        } catch {
            setCopyNote({ tone: 'warn', text: 'Teks tersalin, tetapi gagal dicatat di Lamaran.' });
        }
    }

    const autoLabel = preview && !paragraph ? paragraphs.find((p) => p.code === preview.paragraph) : undefined;
    const autoMotivation = preview && !motivation && preview.motivation ? motivations.find((m) => m.code === preview.motivation) : undefined;
    // Peringatan surat (mis. SKCK) tetap; peringatan halaman/karakter mengikuti teks terakhir.
    const letterWarnings = preview ? preview.warnings.filter((w) => !preview.pdf_warnings.includes(w)) : [];
    const textWarnings = edited ? (measured?.warnings ?? []) : (preview?.pdf_warnings ?? []);
    const warnings = [...letterWarnings, ...textWarnings];
    const pages = edited ? measured?.pages : preview?.pages;
    const attachmentError = Object.entries(errors).find(([key]) => key.startsWith('attachments'))?.[1][0];

    return (
        <AppLayout>
            <Head title="Buat Cover Letter" />
            <h1 className="text-2xl font-semibold">Buat Cover Letter</h1>

            <form onSubmit={submit} className="mt-6 grid gap-4 rounded-lg border border-slate-200 bg-white p-5 md:grid-cols-2">
                <Field label="Perusahaan *" error={errors.company?.[0]}>
                    <input className={inputClass} value={company} onChange={(e) => setCompany(e.target.value)} placeholder="PT Contoh" />
                </Field>
                <Field label="Posisi *" error={errors.position?.[0]}>
                    <input className={inputClass} value={position} onChange={(e) => setPosition(e.target.value)} placeholder="Backend Developer" />
                </Field>
                <Field label="Alamat perusahaan" error={errors.address?.[0]}>
                    <input className={inputClass} value={address} onChange={(e) => setAddress(e.target.value)} />
                </Field>
                <Field label="Penerima" error={errors.recipient?.[0]}>
                    <input className={inputClass} value={recipient} onChange={(e) => setRecipient(e.target.value)} placeholder={defaults.recipient[format]} />
                </Field>
                <Field label="Sumber lowongan" error={errors.source?.[0]}>
                    <input className={inputClass} value={source} onChange={(e) => setSource(e.target.value)} placeholder="situs JobStreet" />
                </Field>

                <fieldset className="text-sm">
                    <legend className="font-medium text-slate-700">Format</legend>
                    <div className="mt-2 flex gap-4">
                        <label className="flex items-center gap-2">
                            <input type="radio" checked={format === 'id'} onChange={() => setFormat('id')} /> Indonesia (formal)
                        </label>
                        <label className="flex items-center gap-2">
                            <input type="radio" checked={format === 'en'} onChange={() => setFormat('en')} /> Inggris
                        </label>
                    </div>
                </fieldset>

                {format === 'id' && (
                    <fieldset className="text-sm md:col-span-2">
                        <legend className="font-medium text-slate-700">Lampiran</legend>
                        <div className="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                            {attachments.map((name) => (
                                <label key={name} className="flex items-center gap-2">
                                    <input type="checkbox" checked={checked.includes(name)} onChange={() => toggleAttachment(name)} />
                                    {name}
                                    {checked.includes(name) && (
                                        <span className="text-xs text-slate-400">#{checked.indexOf(name) + 1}</span>
                                    )}
                                </label>
                            ))}
                        </div>
                        {attachmentError && <span className="mt-1 block text-xs text-red-700">{attachmentError}</span>}
                    </fieldset>
                )}

                <div className="md:col-span-2">
                    <Field label="Teks iklan (opsional, untuk memilih paragraf)" error={errors.ad_text?.[0]}>
                        <textarea className={`${inputClass} h-24`} value={adText} onChange={(e) => setAdText(e.target.value)} placeholder="Tempel isi iklan lowongan di sini" />
                    </Field>
                </div>
                <div className="md:col-span-2">
                    <Field label={`Alasan tertarik (opsional, ${reason.length}/600)`} error={errors.reason?.[0]}>
                        <textarea className={`${inputClass} h-16`} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="1-2 kalimat dari isi iklan atau tulisan Anda sendiri" />
                    </Field>
                    {prefill?.reason && reason === prefill.reason && (
                        <p className="mt-1 text-xs text-violet-800">Diisi dari analisis AI. Periksa dan ubah bila perlu sebelum mengunduh.</p>
                    )}
                </div>

                <Field label="Paragraf peran" error={errors.paragraph?.[0]}>
                    <select className={inputClass} value={paragraph} onChange={(e) => changeParagraph(e.target.value)}>
                        <option value="">
                            Otomatis{autoLabel ? `: ${autoLabel.code} ${autoLabel.label}` : ' (dari kata kunci)'}
                        </option>
                        {paragraphs.map((p) => (
                            <option key={p.code} value={p.code}>
                                {p.code} {p.label}
                            </option>
                        ))}
                    </select>
                </Field>

                <Field label="Kalimat motivasi" error={errors.motivation?.[0]}>
                    <select className={inputClass} value={motivation} onChange={(e) => changeMotivation(e.target.value)}>
                        <option value="">
                            Otomatis{autoMotivation ? `: ${autoMotivation.code} ${autoMotivation.label}` : ' (dari judul posisi)'}
                        </option>
                        {motivations.map((m) => (
                            <option key={m.code} value={m.code}>
                                {m.code} {m.label}
                            </option>
                        ))}
                        <option value={WITHOUT_MOTIVATION}>Tanpa kalimat motivasi</option>
                    </select>
                </Field>

                <div className="flex items-end justify-end md:col-span-2">
                    <button
                        type="submit"
                        disabled={busy}
                        className="rounded-md bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
                    >
                        {busy ? 'Menyusun…' : 'Pratinjau →'}
                    </button>
                </div>
            </form>

            {message && (
                <p className="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{message}</p>
            )}

            {preview && (
                <section className="mt-6 rounded-lg border border-slate-200 bg-white p-5">
                    <div className="flex flex-wrap items-center gap-3">
                        <h2 className="text-lg font-semibold">Pratinjau (bisa diedit)</h2>
                        {tab === 'surat' && (
                            <>
                                <span className="text-xs text-slate-500">
                                    {text.length} karakter ·{' '}
                                    {measuring || pages === undefined ? 'menghitung halaman…' : `${pages} halaman`}
                                    {edited && ' (sudah diedit)'} · {preview.filename}
                                </span>
                                <form method="post" action="/cover-letter/pdf" className="ml-auto text-right">
                                    <input type="hidden" name="_token" value={csrfToken()} />
                                    <input type="hidden" name="text" value={text} />
                                    <input type="hidden" name="filename" value={preview.filename} />
                                    {letterFor && (
                                        <>
                                            <input type="hidden" name="company" value={letterFor.company} />
                                            <input type="hidden" name="position" value={letterFor.position} />
                                            <input type="hidden" name="format" value={letterFor.format} />
                                            <input type="hidden" name="source" value={letterFor.source} />
                                            {prefill?.vacancyId != null && <input type="hidden" name="vacancy_id" value={prefill.vacancyId} />}
                                        </>
                                    )}
                                    <button type="submit" className="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                                        Unduh PDF
                                    </button>
                                    <p className="mt-1 text-xs text-slate-500">Surat yang diunduh otomatis tercatat di Lamaran dengan status Disiapkan.</p>
                                </form>
                            </>
                        )}
                    </div>

                    <div role="tablist" aria-label="Bentuk surat" className="mt-3 flex gap-1 border-b border-slate-200 text-sm">
                        {(
                            [
                                ['surat', 'Surat (PDF)'],
                                ['teks', 'Teks untuk kolom isian'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                role="tab"
                                aria-selected={tab === value}
                                onClick={() => setTab(value)}
                                className={`-mb-px border-b-2 px-3 py-2 font-medium ${
                                    tab === value ? 'border-teal-700 text-teal-800' : 'border-transparent text-slate-500 hover:text-slate-800'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    {warnings.length > 0 && (
                        <ul className="mt-3 list-disc rounded-md border border-amber-200 bg-amber-50 py-2 pl-8 pr-4 text-sm text-amber-800">
                            {warnings.map((w) => (
                                <li key={w}>{w}</li>
                            ))}
                        </ul>
                    )}

                    {tab === 'surat' && (
                        <textarea
                            className="mt-3 h-[36rem] w-full rounded-md border border-slate-300 p-3 font-mono text-sm leading-relaxed"
                            value={text}
                            onChange={(e) => setText(e.target.value)}
                            spellCheck={false}
                        />
                    )}

                    {tab === 'teks' &&
                        (preview.plain_text === null ? (
                            <p className="mt-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                                Impor ulang dokumen profil di Pengaturan untuk memakai kalimat motivasi dan versi teks.{' '}
                                <Link href="/pengaturan" className="font-medium underline">
                                    Buka Pengaturan
                                </Link>
                            </p>
                        ) : (
                            <div className="mt-3 space-y-2">
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="text-xs text-slate-500">
                                        {plainText.length} karakter{editedPlain && ' (sudah diedit)'}
                                    </span>
                                    <div className="ml-auto flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            disabled={plainText.trim() === ''}
                                            onClick={() => void copyAndRecord(plainText)}
                                            className="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-50"
                                        >
                                            Salin semua
                                        </button>
                                        <button
                                            type="button"
                                            disabled={preview.reason_text === ''}
                                            onClick={() => void copyAndRecord(preview.reason_text)}
                                            className="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50 disabled:opacity-50"
                                        >
                                            Salin alasan + motivasi
                                        </button>
                                    </div>
                                </div>
                                {copyNote && (
                                    <p
                                        className={`text-sm ${
                                            copyNote.tone === 'ok' ? 'text-teal-700' : copyNote.tone === 'warn' ? 'text-amber-700' : 'text-red-700'
                                        }`}
                                    >
                                        {copyNote.text}
                                    </p>
                                )}
                                <textarea
                                    className="h-[28rem] w-full rounded-md border border-slate-300 p-3 text-sm leading-relaxed"
                                    value={plainText}
                                    onChange={(e) => setPlainText(e.target.value)}
                                />
                                <div className="text-xs text-slate-500">
                                    <p className="font-medium">
                                        Yang disalin tombol "Salin alasan + motivasi" ({preview.reason_text.length} karakter):
                                    </p>
                                    <p className="mt-1 whitespace-pre-line">{preview.reason_text || '(kosong)'}</p>
                                </div>
                            </div>
                        ))}
                </section>
            )}
        </AppLayout>
    );
}
