<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import PortalComplaintController from '@/actions/App/Http/Controllers/Portal/ComplaintController';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type ComplaintStatus = 'open' | 'in_progress' | 'closed';

type Complaint = {
    id: number;
    subject: string;
    description: string;
    status: ComplaintStatus;
    created_at: string;
};

defineProps<{
    complaints: Complaint[];
}>();

const statusLabel: Record<ComplaintStatus, string> = {
    open: 'Diterima',
    in_progress: 'Diproses',
    closed: 'Selesai',
};

const statusVariant: Record<
    ComplaintStatus,
    'default' | 'secondary' | 'outline'
> = {
    open: 'outline',
    in_progress: 'secondary',
    closed: 'default',
};

function formatDateTime(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));
}
</script>

<template>
    <Head title="Keluhan" />

    <div class="space-y-8">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Keluhan</h1>
            <p class="text-sm text-muted-foreground">
                Laporkan gangguan atau masalah layanan, lalu pantau
                penanganannya di sini.
            </p>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Buat Keluhan Baru</CardTitle>
            </CardHeader>
            <CardContent>
                <Form
                    v-bind="PortalComplaintController.store.form()"
                    reset-on-success
                    v-slot="{ errors, processing }"
                    class="space-y-4"
                >
                    <div class="grid gap-2">
                        <Label for="subject">Judul</Label>
                        <Input
                            id="subject"
                            name="subject"
                            placeholder="Contoh: Internet mati sejak pagi"
                            required
                        />
                        <InputError :message="errors.subject" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="description">Detail Keluhan</Label>
                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            required
                            placeholder="Ceritakan masalahnya, sejak kapan, dan lampu modem yang menyala."
                            class="flex w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                        ></textarea>
                        <InputError :message="errors.description" />
                    </div>

                    <div class="flex justify-end">
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Kirim Keluhan
                        </Button>
                    </div>
                </Form>
            </CardContent>
        </Card>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold">Riwayat Keluhan</h2>

            <p v-if="!complaints.length" class="text-sm text-muted-foreground">
                Belum ada keluhan yang Anda laporkan.
            </p>

            <Card v-for="complaint in complaints" :key="complaint.id">
                <CardHeader
                    class="flex flex-row items-start justify-between gap-4"
                >
                    <div>
                        <CardTitle>{{ complaint.subject }}</CardTitle>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Dilaporkan:
                            {{ formatDateTime(complaint.created_at) }}
                        </p>
                    </div>
                    <Badge :variant="statusVariant[complaint.status]">
                        {{ statusLabel[complaint.status] }}
                    </Badge>
                </CardHeader>
                <CardContent>
                    <p class="text-sm whitespace-pre-line">
                        {{ complaint.description }}
                    </p>
                </CardContent>
            </Card>
        </section>
    </div>
</template>
