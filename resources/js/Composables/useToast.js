import { reactive } from 'vue';

const state = reactive({ items: [] });
let nextId = 1;

function push(type, message, timeout = 4500) {
    if (!message) return;
    const id = nextId++;
    state.items.push({ id, type, message });
    if (timeout) setTimeout(() => dismiss(id), timeout);
}

export function dismiss(id) {
    const index = state.items.findIndex((t) => t.id === id);
    if (index !== -1) state.items.splice(index, 1);
}

export function useToast() {
    return {
        items: state.items,
        success: (m) => push('success', m),
        error: (m) => push('error', m, 7000),
        warning: (m) => push('warning', m, 7000),
        dismiss,
    };
}
