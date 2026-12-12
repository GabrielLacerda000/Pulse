/** The browser-side messages of @laravel/passkeys, which only ships English. */
const translations: Record<string, string> = {
    'Passkeys are not supported in this browser.':
        'Este navegador não oferece suporte a passkeys.',
    'The passkey operation was cancelled.':
        'A operação com a passkey foi cancelada.',
    'This device is already registered as a passkey.':
        'Este dispositivo já está cadastrado como passkey.',
};

export function translatePasskeyError(message: string): string {
    return translations[message] ?? message;
}
