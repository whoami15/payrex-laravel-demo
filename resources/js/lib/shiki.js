import { createHighlighterCore } from 'shiki/core';
import { createJavaScriptRegexEngine } from 'shiki/engine/javascript';

let promise = null;

export function getHighlighter() {
    if (!promise) {
        promise = createHighlighterCore({
            themes: [import('shiki/themes/material-theme-palenight.mjs')],
            langs: [
                import('shiki/langs/php.mjs'),
                import('shiki/langs/javascript.mjs'),
                import('shiki/langs/json.mjs'),
                import('shiki/langs/bash.mjs'),
            ],
            engine: createJavaScriptRegexEngine(),
        }).catch((error) => {
            promise = null;
            throw error;
        });
    }
    return promise;
}
