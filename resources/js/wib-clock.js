const WIB_TIME_FORMATTER = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: false,
});

const WIB_LONG_DATE_FORMATTER = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

const WIB_SHORT_DATE_FORMATTER = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

export function formatWibTime(timestampMs) {
    return WIB_TIME_FORMATTER.format(new Date(timestampMs));
}

export function formatWibLongDate(timestampMs) {
    return WIB_LONG_DATE_FORMATTER.format(new Date(timestampMs));
}

export function formatWibDateTime(timestampMs) {
    const date = new Date(timestampMs);
    return `${WIB_SHORT_DATE_FORMATTER.format(date)}, ${WIB_TIME_FORMATTER.format(date)} WIB`;
}
