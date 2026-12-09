import { Head, Link } from '@inertiajs/react';
import AppLayout from '../layouts/AppLayout';

export default function Home() {
    return (
        <AppLayout>
            <Head title="Beranda" />
            <h1 className="text-2xl font-semibold">Asisten Lamaran</h1>
            <p className="mt-2 text-slate-600">
                Buat surat lamaran dari dokumen profil Anda dalam hitungan detik.
            </p>
            <Link
                href="/cover-letter"
                className="mt-6 inline-block rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
            >
                Buat Cover Letter
            </Link>
        </AppLayout>
    );
}
