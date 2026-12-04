import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * A search box value plus the search actually applied, which only catches up
 * once typing pauses: filtering or reloading then runs once per pause instead
 * of on every keystroke. Clearing the box or pressing Enter applies at once.
 */
export function useDebouncedSearch(initial: string, delayMs: () => number) {
    const search = ref(initial);
    const appliedSearch = ref(initial.trim());
    let timer: ReturnType<typeof setTimeout> | undefined;

    function applyNow(): void {
        clearTimeout(timer);
        appliedSearch.value = search.value.trim();
    }

    /** Sets the box and the applied search together, e.g. from a drill-down. */
    function setSearch(value: string): void {
        clearTimeout(timer);
        search.value = value;
        appliedSearch.value = value.trim();
    }

    watch(search, (value) => {
        clearTimeout(timer);

        if (value.trim() === appliedSearch.value) {
            return;
        }

        if (value.trim() === '') {
            applyNow();

            return;
        }

        timer = setTimeout(applyNow, delayMs());
    });

    onBeforeUnmount(() => clearTimeout(timer));

    return { search, appliedSearch, applyNow, setSearch };
}
