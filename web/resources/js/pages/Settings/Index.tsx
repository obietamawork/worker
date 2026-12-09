import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '../../layouts/AppLayout';

type Props = {
    importedAt: string | null;
    profilePath: string;
};

export default function SettingsIndex({ importedAt, profilePath }: Props) {
    const [busy, setBusy] = useState(false);

    function reimport() {
        router.post('/pengaturan/impor', {}, {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    }

    return (
        <AppLayout>
            <Head title="Pengaturan" />
            <h1 className="text-2xl font-semibold">Pengaturan</h1>

            <section className="mt-6 max-w-2xl rounded-lg border border-slate-200 bg-white p-5">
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

                <button
                    type="button"
                    onClick={reimport}
                    disabled={busy}
                    className="mt-5 rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
                >
                    {busy ? 'Mengimpor…' : 'Impor ulang dokumen'}
                </button>
            </section>
        </AppLayout>
    );
}
