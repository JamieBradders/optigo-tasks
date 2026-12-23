import { readFileSync } from 'node:fs';
import { expect, test } from 'vitest';

type Rgba = [red: number, green: number, blue: number, alpha: number];
type Theme = Record<string, string>;

// Read from disk, because stylesheets are left empty when a test imports them.
const stylesheet = readFileSync('resources/css/app.css', 'utf8');

/** The least contrast WCAG 2.2 AA allows between text and what is behind it. */
const MINIMUM_CONTRAST = 4.5;

/** The least contrast each Category colour was chosen to have in light mode, which is more than WCAG asks for. */
const MINIMUM_CATEGORY_CONTRAST = 6;

const STATUSES = ['backlog', 'todo', 'progress', 'done'];

const CATEGORY_COLORS = [
    'red',
    'orange',
    'amber',
    'green',
    'teal',
    'sky',
    'blue',
    'violet',
    'pink',
    'gray',
];

/** Each text colour, and the backgrounds the design puts it on. */
const TEXT_ON_BACKGROUNDS: Record<string, string[]> = {
    foreground: [
        'background',
        'hover-tint',
        ...STATUSES.map((status) => `status-${status}-column`),
    ],
    'card-foreground': ['card', 'card-hovered'],
    'popover-foreground': ['popover'],
    'primary-foreground': ['primary', 'primary-hovered', 'primary-idle'],
    'secondary-foreground': ['secondary'],
    'accent-foreground': ['accent'],
    'muted-foreground': [
        'background',
        'card-hovered',
        'muted',
        'sidebar',
        ...STATUSES.map((status) => `status-${status}-column`),
    ],
    'sidebar-foreground': ['sidebar'],
    'sidebar-accent-foreground': ['sidebar-accent'],
    'avatar-foreground': ['avatar'],
    'danger-text': ['background', 'popover', 'hover-tint'],
    'due-late': ['card'],
    'due-soon': ['card'],
    ...Object.fromEntries(
        STATUSES.map((status) => [
            `status-${status}-foreground`,
            [`status-${status}`, `status-${status}-column`],
        ]),
    ),
    ...Object.fromEntries(
        CATEGORY_COLORS.map((color) => [
            `category-${color}-foreground`,
            [`category-${color}`],
        ]),
    ),
};

/** Read the custom properties a selector's block declares. */
function declarationsIn(selector: string): Theme {
    const start = stylesheet.indexOf(`\n${selector} {`);
    const block = stylesheet.slice(start, stylesheet.indexOf('\n}', start));

    return Object.fromEntries(
        [...block.matchAll(/--([\w-]+):\s*([^;]+);/g)].map(
            ([, name, value]) => [name, value.trim()],
        ),
    );
}

function toLinear(channel: number): number {
    return channel <= 0.04045
        ? channel / 12.92
        : ((channel + 0.055) / 1.055) ** 2.4;
}

function toEncoded(channel: number): number {
    return channel <= 0.0031308
        ? channel * 12.92
        : 1.055 * channel ** (1 / 2.4) - 0.055;
}

/** Read a hex, `rgb(r g b / a)` or `oklch(l c h / a)` colour as linear light, each channel from 0 to 1. */
function parseColor(color: string): Rgba {
    const hex = /^#([\da-f]{2})([\da-f]{2})([\da-f]{2})$/i.exec(color);

    if (hex !== null) {
        const [red, green, blue] = hex
            .slice(1)
            .map((channel) => toLinear(parseInt(channel, 16) / 255));

        return [red, green, blue, 1];
    }

    const numbers = (color.match(/[\d.]+/g) ?? []).map(Number);

    if (color.startsWith('rgb(')) {
        const [red, green, blue, alpha = 1] = numbers;

        return [
            toLinear(red / 255),
            toLinear(green / 255),
            toLinear(blue / 255),
            alpha,
        ];
    }

    if (color.startsWith('oklch(')) {
        const [lightness, chroma, hue, alpha = 1] = numbers;
        const a = chroma * Math.cos((hue * Math.PI) / 180);
        const b = chroma * Math.sin((hue * Math.PI) / 180);
        const long = (lightness + 0.3963377774 * a + 0.2158037573 * b) ** 3;
        const medium = (lightness - 0.1055613458 * a - 0.0638541728 * b) ** 3;
        const short = (lightness - 0.0894841775 * a - 1.291485548 * b) ** 3;
        const clamp = (channel: number): number =>
            Math.min(1, Math.max(0, channel));

        return [
            clamp(
                4.0767416621 * long -
                    3.3077115913 * medium +
                    0.2309699292 * short,
            ),
            clamp(
                -1.2684380046 * long +
                    2.6097574011 * medium -
                    0.3413193965 * short,
            ),
            clamp(
                -0.0041960863 * long -
                    0.7034186147 * medium +
                    1.707614701 * short,
            ),
            alpha,
        ];
    }

    throw new Error(`Cannot read the colour "${color}".`);
}

function luminance([red, green, blue]: Rgba): number {
    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

/** Lay a translucent colour over an opaque one. Browsers mix the encoded sRGB channels, not linear light. */
function blend(top: Rgba, bottom: Rgba): Rgba {
    const mix = (channel: 0 | 1 | 2): number =>
        toLinear(
            toEncoded(top[channel]) * top[3] +
                toEncoded(bottom[channel]) * (1 - top[3]),
        );

    return [mix(0), mix(1), mix(2), 1];
}

/** The contrast between text and a background, which shows the page through it when it is translucent. */
function contrast(theme: Theme, text: string, background: string): number {
    const colorOf = (name: string): Rgba => {
        if (theme[name] === undefined) {
            throw new Error(`The theme has no --${name}.`);
        }

        return parseColor(theme[name]);
    };

    const page = colorOf('background');
    const behind = colorOf(background);
    const behindLuminance = luminance(blend(behind, page));
    const [darker, lighter] = [
        luminance(colorOf(text)),
        behindLuminance,
    ].toSorted((first, second) => first - second);

    return (lighter + 0.05) / (darker + 0.05);
}

const light = declarationsIn(':root');
const pairs = Object.entries(TEXT_ON_BACKGROUNDS).flatMap(
    ([text, backgrounds]) =>
        backgrounds.map((background) => [text, background] as const),
);

test.each([
    ['black on white', '#000000', '#ffffff', 21],
    ['the lightest grey allowed on white', '#767676', '#ffffff', 4.54],
    ['oklch black on white', 'oklch(0 0 0)', 'oklch(1 0 0)', 21],
    ['red on white', 'oklch(0.627955 0.257683 29.2339)', '#ffffff', 4],
])('contrast is measured as WCAG defines it: %s', (_, text, page, expected) => {
    expect(
        contrast({ text, background: page }, 'text', 'background'),
    ).toBeCloseTo(expected, 1);
});

test('a translucent background shows the page through it', () => {
    // Half black over white is #808080, which black text has a contrast of 5.32 with.
    expect(
        contrast(
            {
                text: '#000000',
                background: '#ffffff',
                tint: 'rgb(0 0 0 / 0.498)',
            },
            'text',
            'tint',
        ),
    ).toBeCloseTo(5.32, 1);
});

test.each(pairs)('%s is readable on %s in light mode', (text, background) => {
    expect(contrast(light, text, background)).toBeGreaterThanOrEqual(
        MINIMUM_CONTRAST,
    );
});

test.each(CATEGORY_COLORS)(
    'a %s category tag has the contrast its colours were chosen for',
    (color) => {
        expect(
            contrast(
                light,
                `category-${color}-foreground`,
                `category-${color}`,
            ),
        ).toBeGreaterThanOrEqual(MINIMUM_CATEGORY_CONTRAST);
    },
);

// Dark mode falls back to the light value of anything it does not declare, as it does in the browser.
const dark = { ...light, ...declarationsIn('.dark') };

test.each(pairs)('%s is readable on %s in dark mode', (text, background) => {
    expect(contrast(dark, text, background)).toBeGreaterThanOrEqual(
        MINIMUM_CONTRAST,
    );
});
