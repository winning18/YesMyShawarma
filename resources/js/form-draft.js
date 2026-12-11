/**
 * Drafts kept on this device while a form is being filled in (owner,
 * 2026-12-11): the market list and the end-of-shift expenses, so a reload,
 * a dropped connection or a timed-out sign-in never loses what was typed.
 * Each draft is one person's (the key carries their user id), kept 7 days,
 * removed once the form is saved. Photos can't be kept: browsers don't
 * allow it. If the browser refuses storage (private mode, full), nothing
 * breaks — there's just no draft.
 */
const PREFIX = 'expresspos-draft:';
const KEEP_FOR = 7 * 24 * 60 * 60 * 1000;

function read(key) {
    try {
        const stored = JSON.parse(localStorage.getItem(key));
        if (!stored || Date.now() - stored.savedAt > KEEP_FOR) {
            localStorage.removeItem(key);
            return null;
        }
        return stored;
    } catch (e) {
        return null;
    }
}

// Old drafts go, whichever page is opened.
try {
    Object.keys(localStorage).filter((key) => key.startsWith(PREFIX)).forEach(read);
} catch (e) {}

window.formDraft = (name) => {
    const key = PREFIX + name;

    return {
        load: () => read(key),
        save(data) {
            try {
                localStorage.setItem(key, JSON.stringify({ savedAt: Date.now(), data }));
            } catch (e) {}
        },
        clear() {
            try {
                localStorage.removeItem(key);
            } catch (e) {}
        },
    };
};
