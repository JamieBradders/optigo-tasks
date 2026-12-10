/**
 * Suggest a Project Key from its name: the initials of a multi-word name
 * ("Marketing Site" → "MS"), or the first three letters of a single word
 * ("Optigo" → "OPT").
 */
export function suggestProjectKey(name: string): string {
    const words = name
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, ' ')
        .trim()
        .split(' ')
        .filter(Boolean);

    if (words.length === 0) {
        return '';
    }

    const key =
        words.length > 1
            ? words.map((word) => word[0]).join('')
            : words[0].slice(0, 3);

    return key.replace(/^[0-9]+/, '').slice(0, 5);
}

/**
 * Clean what the user types into a Key field: uppercase letters and digits
 * only, so the input always shows the Key as it will be stored.
 */
export function normalizeProjectKeyInput(value: string): string {
    return value.toUpperCase().replace(/[^A-Z0-9]/g, '');
}
