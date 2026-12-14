/**
 * Format an amount from centavos to Philippine Peso display string.
 *
 * @param {number} amount - Amount in centavos
 * @returns {string} Formatted amount (e.g., "₱1,500.00")
 */
export function formatAmount(amount) {
    const numeric = Number(amount);
    if (!Number.isFinite(numeric)) return '₱0.00';
    return `₱${(numeric / 100).toLocaleString('en-PH', { minimumFractionDigits: 2 })}`;
}

/**
 * Format a Unix timestamp to a localized date/time string.
 *
 * @param {number|null} ts - Unix timestamp in seconds
 * @returns {string} Formatted date or "—" if null
 */
export function formatTimestamp(ts) {
    if (!ts) return '—';
    return new Date(ts * 1000).toLocaleString();
}

/**
 * Format a peso amount (as a string or number) to a display string.
 * Unlike formatAmount, this takes pesos directly (not centavos).
 *
 * @param {string|number} value - Amount in pesos (e.g., "1000.00" or 1000)
 * @returns {string} Formatted amount (e.g., "₱1,000.00") or empty string if invalid
 */
export function formatPesos(value) {
    const val = parseFloat(value);
    if (isNaN(val)) return '';
    return `₱${val.toLocaleString('en-PH', { minimumFractionDigits: 2 })}`;
}

/**
 * Convert a snake_case string to Title Case.
 *
 * @param {string|null} value - Snake case string (e.g., "requested_by_customer")
 * @returns {string} Title case string (e.g., "Requested By Customer") or "—" if null
 */
export function formatSnakeCase(value) {
    if (!value) return '—';
    return value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

const INDENT = '    ';
// The docs keep code lines at 68 characters or less
const LINE_LIMIT = 68;

/**
 * Mark a value as PHP code, so it is printed as-is instead of as a string.
 *
 * @param {string} code - PHP expression (e.g., "route('checkout.success')")
 * @returns {{ php: string }}
 */
export function php(code) {
    return { php: code };
}

/**
 * Convert a snake_case PayRex parameter name to a camelCase PHP argument name.
 *
 * @param {string} name - e.g. "payment_methods"
 * @returns {string} e.g. "paymentMethods"
 */
function toArgumentName(name) {
    return name.replace(/_([a-z])/g, (_, letter) => letter.toUpperCase());
}

/**
 * Convert a PayRex value to an enum case name, e.g. "requested_by_customer"
 * becomes "RequestedByCustomer".
 *
 * @param {string} value - The enum's backing value
 * @returns {string}
 */
export function toEnumCase(value) {
    return value.replace(/(^|_)([a-z])/g, (_, __, letter) =>
        letter.toUpperCase(),
    );
}

/**
 * Convert a JavaScript value to PHP syntax. Short arrays stay on one line.
 *
 * @param {*} value - String, number, boolean, null, array, object or php()
 * @param {number} depth - Indentation level of the line the value starts on
 * @param {number} prefixLength - Characters before the value on its line
 * @returns {string}
 */
export function toPhpValue(value, depth = 0, prefixLength = 0) {
    if (value === null || value === undefined) return 'null';
    if (typeof value === 'object' && 'php' in value) return value.php;
    if (typeof value === 'string') {
        return `'${value.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
    }
    if (typeof value !== 'object') return String(value);

    const isList = Array.isArray(value);
    const entries = isList
        ? value.map((item) => [null, item])
        : Object.entries(value);
    const render = (key, item, itemDepth) => {
        const prefix = key === null ? '' : `'${key}' => `;

        return prefix + toPhpValue(item, itemDepth, prefix.length);
    };

    const inline = `[${entries.map(([key, item]) => render(key, item, depth)).join(', ')}]`;

    // The line also holds the indentation, the prefix and a trailing comma
    if (
        INDENT.length * depth + prefixLength + inline.length + 1 <=
        LINE_LIMIT
    ) {
        return inline;
    }

    const padding = INDENT.repeat(depth + 1);
    const lines = entries.map(
        ([key, item]) => `${padding}${render(key, item, depth + 1)},`,
    );

    return `[\n${lines.join('\n')}\n${INDENT.repeat(depth)}]`;
}

/**
 * Build the argument list of a resource call with named arguments, the
 * style the package docs use. Top-level PayRex parameter names become
 * camelCase argument names; nested arrays keep PayRex's own keys.
 *
 * @param {object} params - PayRex parameters (snake_case keys)
 * @param {Array} leading - Positional arguments before the named ones
 * @returns {string} e.g. "(\n    amount: 10000,\n)"
 */
export function toPhpArguments(params, leading = []) {
    const lines = [
        ...leading.map((value) => toPhpValue(value, 1)),
        ...Object.entries(params).map(([key, value]) => {
            const prefix = `${toArgumentName(key)}: `;

            return prefix + toPhpValue(value, 1, prefix.length);
        }),
    ];

    if (!lines.length) return '()';

    return `(\n${lines.map((line) => `${INDENT}${line},`).join('\n')}\n)`;
}

/**
 * Build sorted PHP use statements.
 *
 * @param {string[]} classes - Fully qualified class names
 * @returns {string}
 */
export function toPhpImports(classes) {
    return [...new Set(classes)]
        .sort()
        .map((name) => `use ${name};`)
        .join('\n');
}
