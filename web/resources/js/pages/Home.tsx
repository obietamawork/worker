import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '../layouts/AppLayout';

type Variant = 'teknologi' | 'bisnis';

type Props = {
    importedAt: string | null;
    cv: { pages: Record<string, number> | null } | null;
};

const documents = [
    { kind: 'cv', name: 'CV', label: 'CV, dengan foto' },
    { kind: 'resume', name: 'Resume', label: 'Resume, tanpa foto' },
] as const;

const languages = ['id', 'en'] as const;

const variants: { value: Variant; label: string }[] = [
    { value: 'teknologi', label: 'Teknologi' },
    { value: 'bisnis', label: 'Bisnis' },
];

export default function Home({ importedAt, cv }: Props) {
    const [variant, setVariant] = useState<Variant>('teknologi');

    return (
        <AppLayout>
            <Head title="Beranda" />
            <h1 className="text-2xl font-semibold">Asisten Lamaran</h1>
            <p className="mt-2 text-slate-600">
                Buat surat lamaran dari dokumen profil Anda dalam hitungan detik.
            </p>

            <p className="mt-4 text-sm">
                {importedAt ? (
                    <span className="text-slate-600">Dokumen diimpor: {importedAt}</span>
                ) : (
                    <span className="text-amber-700">
                        Dokumen profil belum diimpor.{' '}
                        <Link href="/pengaturan" className="font-medium underline">
                            Buka Pengaturan
                        </Link>
                    </span>
                )}
            </p>

            <div className="mt-6 flex flex-wrap gap-3">
                <Link
                    href="/cover-letter"
                    className="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Buat Cover Letter
                </Link>
                <Link
                    href="/bank-jawaban"
                    className="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:border-teal-600 hover:text-teal-700"
                >
                    Buka Bank Jawaban
                </Link>
                <Link
                    href="/lamaran"
                    className="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:border-teal-600 hover:text-teal-700"
                >
                    Lihat Lamaran
                </Link>
            </div>

            <section className="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-5">
                <h2 className="text-lg font-semibold">Dokumen lamaran</h2>
                {cv ? (
                    <>
                        <div
                            role="radiogroup"
                            aria-labelledby="cv-variant-label"
                            className="mt-3 flex flex-wrap items-center gap-4 text-sm"
                        >
                            <span id="cv-variant-label" className="font-medium text-slate-700">
                                Untuk lowongan:
                            </span>
                            {variants.map(({ value, label }) => (
                                <label key={value} className="flex items-center gap-2">
                                    <input
                                        type="radio"
                                        name="cv-variant"
                                        checked={variant === value}
                                        onChange={() => setVariant(value)}
                                    />{' '}
                                    {label}
                                </label>
                            ))}
                        </div>

                        <div className="mt-4 space-y-3">
                            {documents.map(({ kind, name, label }) => (
                                <div key={kind} className="flex flex-wrap items-center gap-3">
                                    <span className="w-40 text-sm text-slate-700">{label}</span>
                                    {languages.map((lang) => {
                                        const pages = cv.pages?.[`${kind}.${lang}.${variant}`];

                                        return (
                                            <span key={lang} className="flex items-center gap-2">
                                                <a
                                                    href={`/dokumen/${kind}/${lang}?versi=${variant}`}
                                                    className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:border-teal-600 hover:text-teal-700"
                                                >
                                                    Unduh <span className="sr-only">{name} </span>
                                                    {lang.toUpperCase()}
                                                </a>
                                                {pages !== undefined && pages > 2 && (
                                                    <span className="text-xs text-amber-700">⚠ {pages} halaman</span>
                                                )}
                                            </span>
                                        );
                                    })}
                                </div>
                            ))}
                        </div>
                    </>
                ) : (
                    <p className="mt-2 text-sm text-amber-700">
                        CV dan Resume belum diimpor.{' '}
                        <Link href="/pengaturan" className="font-medium underline">
                            Buka Pengaturan
                        </Link>
                    </p>
                )}
            </section>
        </AppLayout>
    );
}
