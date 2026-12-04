<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { Check, ClipboardCopy, FileCode, FileText } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { copyToClipboard } from '@/lib/clipboard';
import { source } from '@/routes/developer/error-logs';
import type { LogEntry } from '@/types/developer';

type SourceSnippet = {
    path: string;
    line: number;
    lines: { number: number; code: string }[];
};

const props = defineProps<{
    entry: LogEntry;
    levelVariant: (
        level: string,
    ) => 'default' | 'secondary' | 'outline' | 'destructive';
}>();

const hideVendor = ref(true);
const activeFrame = ref<{ file: string; line: number } | null>(null);
const snippet = ref<SourceSnippet | null>(null);
const snippetError = ref<string | null>(null);
const copied = ref<'detail' | 'raw' | null>(null);
const http = useHttp();

const visibleFrames = computed(() =>
    hideVendor.value
        ? props.entry.stack.filter((frame) => !frame.is_vendor)
        : props.entry.stack,
);

const vendorFrameCount = computed(
    () => props.entry.stack.filter((frame) => frame.is_vendor).length,
);

const contextRows = computed(() =>
    Object.entries(props.entry.context_data).map(([key, value]) => ({
        key,
        value:
            typeof value === 'string' ? value : JSON.stringify(value, null, 1),
    })),
);

/**
 * The first frame in our own code is usually where the bug is — the
 * exception's own file is often deep inside the framework.
 */
const firstAppFrame = computed(() => {
    const frame = props.entry.stack.find(
        (stackFrame) => !stackFrame.is_vendor && stackFrame.file,
    );

    if (frame?.file && frame.line) {
        return { file: frame.file, line: frame.line };
    }

    const exception = props.entry.exception;

    return exception ? { file: exception.file, line: exception.line } : null;
});

async function loadSnippet(file: string, line: number) {
    activeFrame.value = { file, line };
    snippet.value = null;
    snippetError.value = null;

    try {
        snippet.value = (await http.submit(
            source({ query: { path: file, line } }),
        )) as SourceSnippet;
    } catch {
        snippetError.value =
            'Source tidak tersedia (file di luar project / vendor tidak terpasang / bukan file PHP).';
    }
}

watch(
    () => props.entry.id,
    () => {
        snippet.value = null;
        snippetError.value = null;
        activeFrame.value = null;

        const exceptionFile = props.entry.exception;
        const target =
            exceptionFile && !exceptionFile.file.includes('vendor/')
                ? { file: exceptionFile.file, line: exceptionFile.line }
                : firstAppFrame.value;

        if (target) {
            loadSnippet(target.file, target.line);
        }
    },
    { immediate: true },
);

function isActive(file: string | null, line: number | null): boolean {
    return (
        activeFrame.value !== null &&
        activeFrame.value.file === file &&
        activeFrame.value.line === line
    );
}

function buildDetailText(): string {
    const entry = props.entry;
    const parts: string[] = [
        `[${entry.datetime}] ${entry.environment}.${entry.level.toUpperCase()}`,
        `Message: ${entry.message}`,
    ];

    if (entry.exception) {
        parts.push(
            '',
            `Exception: ${entry.exception.class} (code: ${entry.exception.code})`,
            `Exception message: ${entry.exception.message}`,
            `Location: ${entry.exception.file}:${entry.exception.line}`,
        );
    }

    for (const previous of entry.previous) {
        parts.push(
            `Caused by: ${previous.class}: ${previous.message} at ${previous.file}:${previous.line}`,
        );
    }

    if (contextRows.value.length > 0) {
        parts.push('', 'Context:');

        for (const row of contextRows.value) {
            parts.push(`  ${row.key}: ${row.value}`);
        }
    }

    if (snippet.value) {
        parts.push('', `Source (${snippet.value.path}):`);

        for (const line of snippet.value.lines) {
            const marker = line.number === snippet.value.line ? '>' : ' ';
            parts.push(
                `${marker}${String(line.number).padStart(5)} | ${line.code}`,
            );
        }
    }

    if (entry.stack.length > 0) {
        parts.push('', 'Stack trace:');

        for (const frame of entry.stack) {
            const location = frame.file
                ? `${frame.file}(${frame.line})`
                : '[internal]';
            parts.push(`#${frame.index} ${location}: ${frame.call}`);
        }
    }

    return parts.join('\n');
}

async function copy(kind: 'detail' | 'raw') {
    const text = kind === 'detail' ? buildDetailText() : props.entry.raw;
    const ok = await copyToClipboard(text);

    if (!ok) {
        toast.error('Gagal menyalin ke clipboard.');

        return;
    }

    copied.value = kind;
    toast.success(
        kind === 'detail' ? 'Detail error disalin.' : 'Raw log disalin.',
    );
    setTimeout(() => {
        if (copied.value === kind) {
            copied.value = null;
        }
    }, 2000);
}
</script>

<template>
    <div class="flex min-h-0 flex-col gap-4 overflow-y-auto pr-1">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <Badge :variant="levelVariant(entry.level)">
                    {{ entry.level.toUpperCase() }}
                </Badge>
                <span class="font-mono text-sm">{{ entry.datetime }}</span>
                <Badge variant="outline">{{ entry.environment }}</Badge>
            </div>
            <div class="flex gap-2">
                <Button size="sm" variant="default" @click="copy('detail')">
                    <Check v-if="copied === 'detail'" class="size-4" />
                    <ClipboardCopy v-else class="size-4" />
                    Copy Detail
                </Button>
                <Button size="sm" variant="outline" @click="copy('raw')">
                    <Check v-if="copied === 'raw'" class="size-4" />
                    <FileText v-else class="size-4" />
                    Copy Raw
                </Button>
            </div>
        </div>

        <section
            v-if="entry.exception"
            class="rounded-md border border-destructive/40 bg-destructive/5 p-3"
        >
            <p class="font-mono text-xs text-destructive">
                {{ entry.exception.class }}
                <span class="text-muted-foreground">
                    (code: {{ entry.exception.code }})
                </span>
            </p>
            <p class="mt-1 text-sm font-medium break-words">
                {{ entry.exception.message }}
            </p>
            <button
                type="button"
                class="mt-1 font-mono text-xs text-muted-foreground underline-offset-2 hover:underline"
                @click="loadSnippet(entry.exception.file, entry.exception.line)"
            >
                {{ entry.exception.file }}:{{ entry.exception.line }}
            </button>
            <div
                v-for="(previous, i) in entry.previous"
                :key="i"
                class="mt-2 border-t border-destructive/20 pt-2 text-xs"
            >
                <span class="text-muted-foreground">Caused by </span>
                <span class="font-mono">{{ previous.class }}</span
                >:
                {{ previous.message }}
                <span class="font-mono text-muted-foreground">
                    ({{ previous.file }}:{{ previous.line }})
                </span>
            </div>
        </section>
        <pre
            v-else
            class="rounded-md bg-muted p-3 text-xs break-all whitespace-pre-wrap"
            >{{ entry.message }}</pre>

        <section v-if="contextRows.length > 0">
            <h3
                class="mb-2 text-xs font-semibold text-muted-foreground uppercase"
            >
                Context / Request
            </h3>
            <dl
                class="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1 rounded-md border p-3 text-xs"
            >
                <template v-for="row in contextRows" :key="row.key">
                    <dt class="font-mono text-muted-foreground">
                        {{ row.key }}
                    </dt>
                    <dd class="font-mono break-all whitespace-pre-wrap">
                        {{ row.value }}
                    </dd>
                </template>
            </dl>
        </section>

        <section v-if="activeFrame">
            <h3
                class="mb-2 flex items-center gap-1 text-xs font-semibold text-muted-foreground uppercase"
            >
                <FileCode class="size-3.5" />
                Source: {{ activeFrame.file }}:{{ activeFrame.line }}
            </h3>
            <div v-if="http.processing" class="flex justify-center p-4">
                <Spinner />
            </div>
            <p
                v-else-if="snippetError"
                class="rounded-md bg-muted p-3 text-xs text-muted-foreground"
            >
                {{ snippetError }}
            </p>
            <div
                v-else-if="snippet"
                class="overflow-x-auto rounded-md bg-muted py-2 font-mono text-[11px] leading-relaxed"
            >
                <div
                    v-for="line in snippet.lines"
                    :key="line.number"
                    class="flex px-3 whitespace-pre"
                    :class="
                        line.number === snippet.line
                            ? 'bg-destructive/15 font-semibold'
                            : ''
                    "
                >
                    <span
                        class="mr-4 w-10 shrink-0 text-right text-muted-foreground select-none"
                        >{{ line.number }}</span
                    >
                    <span>{{ line.code }}</span>
                </div>
            </div>
        </section>

        <section v-if="entry.stack.length > 0">
            <div class="mb-2 flex items-center justify-between">
                <h3
                    class="text-xs font-semibold text-muted-foreground uppercase"
                >
                    Stack Trace ({{ entry.stack.length }} frame)
                </h3>
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="hide-vendor"
                        :model-value="hideVendor"
                        @update:model-value="(value) => (hideVendor = !!value)"
                    />
                    <Label for="hide-vendor" class="text-xs">
                        Sembunyikan vendor ({{ vendorFrameCount }})
                    </Label>
                </div>
            </div>
            <ol class="divide-y rounded-md border text-xs">
                <li
                    v-for="frame in visibleFrames"
                    :key="frame.index"
                    class="flex gap-3 px-3 py-1.5"
                    :class="[
                        frame.file ? 'cursor-pointer hover:bg-muted/60' : '',
                        isActive(frame.file, frame.line) ? 'bg-muted' : '',
                        frame.is_vendor ? 'text-muted-foreground' : '',
                    ]"
                    @click="
                        frame.file && frame.line
                            ? loadSnippet(frame.file, frame.line)
                            : undefined
                    "
                >
                    <span class="w-8 shrink-0 font-mono text-muted-foreground">
                        #{{ frame.index }}
                    </span>
                    <div class="min-w-0">
                        <p class="font-mono break-all">{{ frame.call }}</p>
                        <p
                            v-if="frame.file"
                            class="font-mono break-all text-muted-foreground"
                        >
                            {{ frame.file }}:{{ frame.line }}
                        </p>
                    </div>
                </li>
                <li
                    v-if="visibleFrames.length === 0"
                    class="px-3 py-2 text-muted-foreground"
                >
                    Semua frame berasal dari vendor.
                </li>
            </ol>
        </section>

        <details class="text-xs">
            <summary class="cursor-pointer text-muted-foreground">
                Raw log
            </summary>
            <pre
                class="mt-2 max-h-[40vh] overflow-auto rounded-md bg-muted p-3 font-mono text-[11px] whitespace-pre"
                >{{ entry.raw }}</pre>
        </details>
    </div>
</template>
