import { Head, Link } from '@inertiajs/react';
import AppLayout from '../layouts/AppLayout';

type Props = {
    importedAt: string | null;
};

export default function Home({ importedAt }: Props) {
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
        </AppLayout>
    );
}
