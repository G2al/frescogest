// Chi installa il sito come app sul telefono (PWA, aggiunta alla schermata Home)
// non ha la barra del browser: qualsiasi link si limita ad aprire il PDF a
// schermo, senza alcuna interazione possibile. L'unico modo per farlo salvare
// (su File, OneDrive, ecc.) da dentro l'app installata è passare dalla finestra
// di condivisione nativa. Nel browser normale, dove il download diretto
// funziona già, questa stessa funzione fa comunque da apripista: se la
// condivisione non è disponibile, si limita ad aprire il link come prima.
export async function shareOrDownload(url) {
    try {
        const response = await fetch(url, { credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error('download fallito');
        }

        const disposition = response.headers.get('content-disposition') || '';
        const match = disposition.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i);
        const filename = match ? decodeURIComponent(match[1]) : 'documento.pdf';
        const blob = await response.blob();
        const file = new File([blob], filename, { type: blob.type || 'application/pdf' });

        if (navigator.canShare && navigator.canShare({ files: [file] })) {
            await navigator.share({ files: [file] });

            return;
        }

        throw new Error('condivisione non disponibile');
    } catch (error) {
        if (error && error.name === 'AbortError') {
            return;
        }

        window.open(url, '_blank', 'noopener,noreferrer');
    }
}
