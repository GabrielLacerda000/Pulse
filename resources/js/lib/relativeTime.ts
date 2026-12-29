const formatter = new Intl.RelativeTimeFormat('pt-BR', {
    numeric: 'auto',
    style: 'short',
});

/** How long ago an instant was, as in "há 25 min" or "ontem". */
export function relativeTime(value: string): string {
    const minutes = Math.round(
        (new Date(value).getTime() - Date.now()) / 60000,
    );

    if (Math.abs(minutes) < 60) {
        return formatter.format(minutes, 'minute');
    }

    const hours = Math.round(minutes / 60);

    if (Math.abs(hours) < 24) {
        return formatter.format(hours, 'hour');
    }

    return formatter.format(Math.round(hours / 24), 'day');
}
