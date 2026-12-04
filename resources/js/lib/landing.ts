/** Website content edited by the admin on the "Website" page. */
export type SiteContent = {
    whatsapp: string;
    email: string | null;
    address: string | null;
    service_area: string;
    hours_days: string;
    hours_time: string;
    hero_title: string;
    hero_subtitle: string;
    about_title: string;
    about_body: string;
    hero_image: string | null;
    about_image: string | null;
    steps_image: string | null;
};

/** wa.me link with an optional pre-filled message. */
export function whatsappLink(number: string, message?: string): string {
    const base = `https://wa.me/${number}`;

    return message ? `${base}?text=${encodeURIComponent(message)}` : base;
}

/** `6281234567890` → `0812-3456-7890` for display. */
export function formatWhatsapp(number: string): string {
    const local = number.startsWith('62') ? `0${number.slice(2)}` : number;

    return local.replace(/^(\d{4})(\d{4})(\d+)$/, '$1-$2-$3');
}

export const NAV_LINKS = [
    { label: 'Paket', href: '#paket' },
    { label: 'Tentang', href: '#tentang' },
    { label: 'Cara Daftar', href: '#cara' },
    { label: 'FAQ', href: '#faq' },
    { label: 'Kontak', href: '#kontak' },
];
