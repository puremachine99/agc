export type ParsedLocation = { latitude: number; longitude: number };

function toLocation(latRaw: string, lngRaw: string): ParsedLocation | null {
    const latitude = Number(latRaw);
    const longitude = Number(lngRaw);

    if (
        !Number.isFinite(latitude) ||
        !Number.isFinite(longitude) ||
        latitude < -90 ||
        latitude > 90 ||
        longitude < -180 ||
        longitude > 180
    ) {
        return null;
    }

    return { latitude, longitude };
}

const COORD = /-?\d{1,3}(?:\.\d+)?/.source;
const PAIR = new RegExp(`(${COORD}),\\s*(${COORD})`, 'g');

/**
 * Indonesian-locale pair with decimal commas, e.g. `-8,0784512, 112,1570250`.
 * Without this, PAIR would read it as `-8, 78`.
 */
const DECIMAL_COMMA_PAIR =
    /(?<![\d.,])(-?\d{1,3}),(\d+)\s*[,;\s]\s*(-?\d{1,3}),(\d+)(?![\d.,])/;

/**
 * Extract latitude/longitude from a pasted WhatsApp "share location" link.
 * WhatsApp copies a plain Google Maps URL (e.g. `https://maps.google.com/?q=LAT,LNG`),
 * but people also paste `geo:`, `/@LAT,LNG`, or other Maps URL variants — so
 * this tries the common patterns before falling back to the first
 * plausible "LAT,LNG" pair found anywhere in the string. Shortened links
 * (goo.gl/maps, maps.app.goo.gl) can't be resolved client-side and return null.
 */
export function parseLocationLink(input: string): ParsedLocation | null {
    const value = input.trim();

    if (!value) {
        return null;
    }

    const geoMatch = value.match(new RegExp(`^geo:(${COORD}),(${COORD})`, 'i'));

    if (geoMatch) {
        return toLocation(geoMatch[1], geoMatch[2]);
    }

    const queryMatch = value.match(
        new RegExp(`[?&](?:q|query)=(${COORD}),(${COORD})`, 'i'),
    );

    if (queryMatch) {
        return toLocation(queryMatch[1], queryMatch[2]);
    }

    const atMatch = value.match(new RegExp(`@(${COORD}),(${COORD})`));

    if (atMatch) {
        return toLocation(atMatch[1], atMatch[2]);
    }

    const decimalCommaMatch = value.match(DECIMAL_COMMA_PAIR);

    if (decimalCommaMatch) {
        const location = toLocation(
            `${decimalCommaMatch[1]}.${decimalCommaMatch[2]}`,
            `${decimalCommaMatch[3]}.${decimalCommaMatch[4]}`,
        );

        if (location) {
            return location;
        }
    }

    for (const match of value.matchAll(PAIR)) {
        const location = toLocation(match[1], match[2]);

        if (location) {
            return location;
        }
    }

    return null;
}

/** `-8.0954, 112.1609` with fixed precision (~11 cm), handy for copying. */
export function formatCoordinates(latitude: number, longitude: number): string {
    return `${latitude.toFixed(6)}, ${longitude.toFixed(6)}`;
}

/** Google Maps link for a point; it parses back via parseLocationLink(). */
export function googleMapsLink(latitude: number, longitude: number): string {
    return `https://www.google.com/maps?q=${latitude.toFixed(6)},${longitude.toFixed(6)}`;
}
