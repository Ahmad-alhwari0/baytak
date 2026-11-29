// Keep the login redirect and the upload form in agreement.
export function needsIdentityDocuments(record, now = new Date()) {
    if (!record) return true;
    if (['pending', 'under_review'].includes(record.status)) return false;
    if (record.status !== 'approved') return true;
    if (!record.document_expires_at) return false;

    // A document remains valid throughout its expiry date in Jordan.
    const parts = new Intl.DateTimeFormat('en', {
        timeZone: 'Asia/Amman', year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(now);
    const year = parts.find(part => part.type === 'year').value;
    const month = parts.find(part => part.type === 'month').value;
    const day = parts.find(part => part.type === 'day').value;
    const today = `${year}-${month}-${day}`;

    return String(record.document_expires_at).slice(0, 10) < today;
}
