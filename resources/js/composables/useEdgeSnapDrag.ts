import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { CSSProperties } from 'vue';

type Side = 'left' | 'right';

type SavedPosition = {
    side: Side;
    /** Vertical position as a share of the viewport, so it survives resizes. */
    topRatio: number;
};

type Options = {
    /** localStorage key the position is remembered under. */
    storageKey: string;
    /** Width/height of the element in px. */
    size: number;
    /** Gap to the screen edge in px. */
    margin?: number;
    /** Distance from the bottom when there is no saved position. */
    defaultBottom?: number;
};

/** Movement (px) before a press counts as a drag rather than a click. */
const DRAG_THRESHOLD = 6;

/**
 * A floating element the user can drag anywhere; on release it snaps to the
 * nearer left or right edge and remembers where it was put.
 */
export function useEdgeSnapDrag({
    storageKey,
    size,
    margin = 12,
    defaultBottom = 80,
}: Options) {
    const viewportWidth = ref(window.innerWidth);
    const viewportHeight = ref(window.innerHeight);

    const side = ref<Side>('right');
    const top = ref(window.innerHeight - size - defaultBottom);

    const isDragging = ref(false);
    const dragLeft = ref(0);

    let pointerId: number | null = null;
    let startX = 0;
    let startY = 0;
    let offsetX = 0;
    let offsetY = 0;
    /** Set after a drag so the click that follows the release is ignored. */
    let suppressClick = false;

    function clampTop(value: number): number {
        return Math.min(
            Math.max(value, margin),
            Math.max(margin, viewportHeight.value - size - margin),
        );
    }

    function restore() {
        try {
            const saved = JSON.parse(
                localStorage.getItem(storageKey) ?? 'null',
            ) as SavedPosition | null;

            if (saved && (saved.side === 'left' || saved.side === 'right')) {
                side.value = saved.side;
                top.value = clampTop(saved.topRatio * viewportHeight.value);

                return;
            }
        } catch {
            // Corrupt value: fall back to the default spot.
        }

        top.value = clampTop(top.value);
    }

    function save() {
        localStorage.setItem(
            storageKey,
            JSON.stringify({
                side: side.value,
                topRatio: top.value / viewportHeight.value,
            } satisfies SavedPosition),
        );
    }

    function snappedLeft(): number {
        return side.value === 'left'
            ? margin
            : viewportWidth.value - size - margin;
    }

    function onPointerDown(event: PointerEvent) {
        if (event.button !== 0) {
            return;
        }

        const rect = (
            event.currentTarget as HTMLElement
        ).getBoundingClientRect();

        pointerId = event.pointerId;
        // A touch drag gets no click afterwards, so never carry this over.
        suppressClick = false;
        startX = event.clientX;
        startY = event.clientY;
        offsetX = event.clientX - rect.left;
        offsetY = event.clientY - rect.top;
        dragLeft.value = rect.left;
        (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    }

    function onPointerMove(event: PointerEvent) {
        if (pointerId !== event.pointerId) {
            return;
        }

        if (
            !isDragging.value &&
            Math.hypot(event.clientX - startX, event.clientY - startY) <
                DRAG_THRESHOLD
        ) {
            return;
        }

        isDragging.value = true;
        dragLeft.value = Math.min(
            Math.max(event.clientX - offsetX, 0),
            viewportWidth.value - size,
        );
        top.value = clampTop(event.clientY - offsetY);
    }

    function onPointerUp(event: PointerEvent) {
        if (pointerId !== event.pointerId) {
            return;
        }

        pointerId = null;

        if (!isDragging.value) {
            return;
        }

        isDragging.value = false;
        suppressClick = true;
        side.value =
            dragLeft.value + size / 2 < viewportWidth.value / 2
                ? 'left'
                : 'right';
        save();
    }

    /** Wrap the element's click handler so a drag doesn't also open it. */
    function guardClick(handler: () => void) {
        return () => {
            if (suppressClick) {
                suppressClick = false;

                return;
            }

            handler();
        };
    }

    function onResize() {
        viewportWidth.value = window.innerWidth;
        viewportHeight.value = window.innerHeight;
        top.value = clampTop(top.value);
    }

    onMounted(() => {
        restore();
        window.addEventListener('resize', onResize);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('resize', onResize);
    });

    const style = computed<CSSProperties>(() => ({
        position: 'fixed',
        top: `${top.value}px`,
        left: `${isDragging.value ? dragLeft.value : snappedLeft()}px`,
        width: `${size}px`,
        height: `${size}px`,
        touchAction: 'none',
        transition: isDragging.value
            ? 'none'
            : 'left 0.25s ease-out, top 0.25s ease-out',
    }));

    return {
        style,
        side,
        isDragging,
        guardClick,
        listeners: {
            pointerdown: onPointerDown,
            pointermove: onPointerMove,
            pointerup: onPointerUp,
            pointercancel: onPointerUp,
        },
    };
}
