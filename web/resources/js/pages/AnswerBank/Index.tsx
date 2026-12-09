import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import AppLayout from '../../layouts/AppLayout';

type Tone = 'normal' | 'muted' | 'warning' | 'danger';
type Lang = 'id' | 'en';

type BankItem = {
    key: string;
    label: string;
    id: string | null;
    en: string | null;
    long: boolean;
    limit: number | null;
    pending: boolean;
    note: string | null;
    tone: Tone;
};

type BankGroup = { name: string | null; items: BankItem[] };
type BankCategory = { name: string; slug: string; groups: BankGroup[] };

type Props = {
    importedAt: string | null;
    categories: BankCategory[] | null;
};

const LANG_KEY = 'bank-jawaban.lang';

const TONE_CLASS: Record<Tone, string> = {
    normal: 'bg-slate-100 text-slate-700',
    muted: 'bg-slate-50 text-slate-400',
    warning: 'bg-amber-100 text-amber-800',
    danger: 'bg-red-100 text-red-800',
};

function readLang(): Lang {
    try {
        return window.localStorage.getItem(LANG_KEY) === 'en' ? 'en' : 'id';
    } catch {
        return 'id';
    }
}

/** Menyalin ke clipboard. Kalau Clipboard API gagal, pakai cara lama lewat textarea tersembunyi. */
async function copyText(text: string): Promise<boolean> {
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch {
        // lanjut ke cara lama
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();

    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    }
    area.remove();

    return ok;
}

/** Teks yang tampil dan disalin untuk bahasa terpilih, beserta bahasa yang belum ada versinya. */
function shown(item: BankItem, lang: Lang): { text: string | null; missing: Lang | null } {
    const primary = lang === 'en' ? item.en : item.id;
    const other = lang === 'en' ? item.id : item.en;

    if (primary !== null) {
        return { text: primary, missing: null };
    }

    return { text: other, missing: item.long && other !== null ? lang : null };
}

function includes(text: string | null, query: string): boolean {
    return text !== null && text.toLowerCase().includes(query);
}

function filterCategories(categories: BankCategory[], rawQuery: string): BankCategory[] {
    const query = rawQuery.trim().toLowerCase();

    return categories.flatMap((category) => {
        const categoryMatches = query === '' || category.name.toLowerCase().includes(query);

        const groups = category.groups.flatMap((group) => {
            const groupMatches = categoryMatches || includes(group.name, query);
            const items = groupMatches
                ? group.items
                : group.items.filter((item) => [item.label, item.id, item.en].some((text) => includes(text, query)));

            return items.length > 0 ? [{ ...group, items }] : [];
        });

        return groups.length > 0 ? [{ ...category, groups }] : [];
    });
}

function CopyButton({ text }: { text: string }) {
    const [state, setState] = useState<'idle' | 'copied' | 'failed'>('idle');
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    async function copy() {
        const ok = await copyText(text);
        setState(ok ? 'copied' : 'failed');
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => setState('idle'), ok ? 2000 : 4000);
    }

    const label = state === 'copied' ? 'Tersalin' : state === 'failed' ? 'Gagal menyalin' : 'Salin';
    const style =
        state === 'copied'
            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
            : state === 'failed'
              ? 'border-red-300 bg-red-50 text-red-700'
              : 'border-slate-300 bg-white text-slate-700 hover:border-teal-600 hover:text-teal-700';

    return (
        <button
            type="button"
            onClick={copy}
            className={`whitespace-nowrap rounded-md border px-3 py-1 text-xs font-semibold ${style}`}
        >
            {label}
        </button>
    );
}

function ItemRow({ item, lang }: { item: BankItem; lang: Lang }) {
    if (item.pending) {
        return (
            <div className="grid gap-1 py-3 sm:grid-cols-[13rem_1fr_auto] sm:gap-4">
                <div className="text-sm font-medium text-slate-600">{item.label}</div>
                <div className="text-sm text-amber-700">
                    <span className="font-semibold">Belum diisi</span>
                    {item.id && <span> · {item.id}</span>}
                </div>
                <div />
            </div>
        );
    }

    const { text, missing } = shown(item, lang);
    const value = text ?? '';
    const length = value.length;
    const over = item.limit !== null && length > item.limit;

    return (
        <div className="grid gap-1 py-3 sm:grid-cols-[13rem_1fr_auto] sm:gap-4">
            <div className="text-sm font-medium text-slate-600">
                {item.label}
                {item.note && (
                    <span className={`ml-2 inline-block rounded px-1.5 py-0.5 text-xs font-medium ${TONE_CLASS[item.tone]}`}>
                        {item.note}
                    </span>
                )}
            </div>
            <div className="min-w-0">
                {item.long ? (
                    <div className="whitespace-pre-line rounded-md bg-slate-50 p-3 text-sm leading-relaxed text-slate-900">
                        {value}
                    </div>
                ) : (
                    <div className="break-words text-sm text-slate-900">{value}</div>
                )}
                {missing && (
                    <div className="mt-1 text-xs text-slate-500">
                        (belum ada versi {missing === 'en' ? 'EN' : 'ID'})
                    </div>
                )}
            </div>
            <div className="flex items-start gap-3">
                <span className={`pt-1 text-xs tabular-nums ${over ? 'font-semibold text-red-600' : 'text-slate-400'}`}>
                    {item.limit !== null ? `${length}/${item.limit}` : length}
                </span>
                <CopyButton text={value} />
            </div>
        </div>
    );
}

export default function AnswerBankIndex({ importedAt, categories }: Props) {
    const [lang, setLang] = useState<Lang>(readLang);
    const [query, setQuery] = useState('');

    useEffect(() => {
        try {
            window.localStorage.setItem(LANG_KEY, lang);
        } catch {
            // localStorage tidak tersedia: pilihan bahasa hanya berlaku sampai halaman ditutup
        }
    }, [lang]);

    const visible = useMemo(() => filterCategories(categories ?? [], query), [categories, query]);

    if (categories === null) {
        return (
            <AppLayout>
                <Head title="Bank Jawaban" />
                <h1 className="text-2xl font-semibold">Bank Jawaban</h1>
                <div className="mt-6 max-w-2xl rounded-lg border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800">
                    Bank jawaban belum diimpor.{' '}
                    <Link href="/pengaturan" className="font-semibold underline">
                        Buka Pengaturan
                    </Link>{' '}
                    → Impor ulang dokumen.
                </div>
            </AppLayout>
        );
    }

    return (
        <AppLayout>
            <Head title="Bank Jawaban" />

            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">Bank Jawaban</h1>
                    <p className="mt-1 text-sm text-slate-600">
                        Klik <span className="font-medium">Salin</span>, lalu tempel di form lamaran.
                        {importedAt && <span className="text-slate-500"> Dokumen diimpor: {importedAt}.</span>}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <input
                        type="search"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Cari isian, mis. email atau IPK"
                        aria-label="Cari isian"
                        className="w-72 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
                    />
                    <div className="inline-flex rounded-md border border-slate-300 bg-white p-0.5" role="group" aria-label="Bahasa">
                        {(['id', 'en'] as const).map((code) => (
                            <button
                                key={code}
                                type="button"
                                onClick={() => setLang(code)}
                                aria-pressed={lang === code}
                                className={`rounded px-3 py-1.5 text-sm font-semibold ${
                                    lang === code ? 'bg-teal-700 text-white' : 'text-slate-600 hover:text-slate-900'
                                }`}
                            >
                                {code.toUpperCase()}
                            </button>
                        ))}
                    </div>
                </div>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-[13rem_1fr]">
                <nav className="lg:sticky lg:top-4 lg:self-start" aria-label="Kategori">
                    <ul className="flex flex-wrap gap-1 lg:flex-col">
                        {visible.map((category) => (
                            <li key={category.slug}>
                                <a
                                    href={`#${category.slug}`}
                                    className="flex items-center justify-between gap-3 rounded-md px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-100"
                                >
                                    <span>{category.name}</span>
                                    <span className="text-xs text-slate-400">
                                        {category.groups.reduce((sum, group) => sum + group.items.length, 0)}
                                    </span>
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>

                <div className="min-w-0 space-y-6">
                    {visible.length === 0 && (
                        <p className="rounded-lg border border-slate-200 bg-white p-5 text-sm text-slate-600">
                            Tidak ada isian yang cocok.
                        </p>
                    )}

                    {visible.map((category) => (
                        <section
                            key={category.slug}
                            id={category.slug}
                            className="scroll-mt-4 rounded-lg border border-slate-200 bg-white px-5 py-4"
                        >
                            <h2 className="text-lg font-semibold">{category.name}</h2>

                            {category.groups.map((group, index) => (
                                <div key={`${category.slug}-${index}`} className="mt-3">
                                    {group.name && (
                                        <h3 className="border-b border-slate-100 pb-1 text-sm font-semibold text-teal-800">
                                            {group.name}
                                        </h3>
                                    )}
                                    <div className="divide-y divide-slate-100">
                                        {group.items.map((item) => (
                                            <ItemRow key={item.key} item={item} lang={lang} />
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </section>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
