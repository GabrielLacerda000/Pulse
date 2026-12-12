import { computed, ref, watch } from 'vue';

const CONTENT_ENTER =
    'animate-in duration-300 ease-out fade-in-0 slide-in-from-bottom-2 motion-reduce:animate-none';

/**
 * Softens the swap of filtered content, like the Agent/Contact tabs of a
 * Conversation. Bind `contentKey` as `:key` and `contentClass` as `:class` on
 * the element holding the content. Nothing animates until the key first
 * changes, so opening a page stays still.
 */
export function useContentEnter(source: () => string) {
    const hasChanged = ref(false);
    const contentKey = computed(source);

    watch(contentKey, () => {
        hasChanged.value = true;
    });

    const contentClass = computed(() =>
        hasChanged.value ? CONTENT_ENTER : '',
    );

    return { contentKey, contentClass };
}
