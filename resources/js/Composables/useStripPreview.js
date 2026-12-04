import { ref, watch } from 'vue';

/**
 * Debounced URL of the server-rendered strip for the editor preview. The PNG comes from the same
 * renderer as the real pass, so what the owner sees is what customers get.
 *
 * @param {() => object} params  reactive getter: { program?, stamps, stamps_required, background, foreground, label, icon }
 */
export function useStripPreview(params, delay = 250) {
    const build = () => {
        const query = Object.fromEntries(Object.entries({ scale: 2, ...params() }).filter(([, v]) => v !== null && v !== undefined && v !== ''));
        return route('img.preview-strip', query);
    };

    const url = ref(build());
    let timer;
    watch(params, () => {
        clearTimeout(timer);
        timer = setTimeout(() => (url.value = build()), delay);
    }, { deep: true });

    return url;
}
