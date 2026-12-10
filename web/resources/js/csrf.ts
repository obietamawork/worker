/** Token CSRF dari tag meta di app.blade.php, untuk permintaan fetch() (bukan lewat router Inertia). */
export function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/** Mengunduh jawaban PDF sebagai file, memakai nama dari Content-Disposition. */
export async function downloadPdf(response: Response, fallbackName: string): Promise<void> {
    const name = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? fallbackName;
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
