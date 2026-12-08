const phoneMaskOptions = { mask: ['(##) ####-####', '(##) #####-####'] };

/** A non-Brazilian number, written with its "+" country code. */
function isForeignPhone(phone: string | null | undefined): boolean {
    return !!phone && phone.startsWith('+') && !phone.startsWith('+55');
}

function formatPhoneDisplay(phone: string | null | undefined): string {
    if (!phone) {
        return '';
    }

    if (isForeignPhone(phone)) {
        return phone;
    }

    let digits = phone.replace(/\D/g, '');

    if (digits.length > 11 && digits.startsWith('55')) {
        digits = digits.slice(2);
    }

    if (digits.length === 11) {
        return digits.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
    }

    if (digits.length === 10) {
        return digits.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3');
    }

    return phone;
}

function stripPhoneDigits(phone: string | null | undefined): string {
    return (phone ?? '').replace(/\D/g, '');
}

/** What a Lead form saves: digits only, keeping a foreign number's "+". */
function toSubmittedPhone(phone: string | null | undefined): string {
    const digits = stripPhoneDigits(phone);

    return isForeignPhone(phone) ? `+${digits}` : digits;
}

export function usePhoneMask() {
    return {
        phoneMaskOptions,
        isForeignPhone,
        formatPhoneDisplay,
        stripPhoneDigits,
        toSubmittedPhone,
    };
}
