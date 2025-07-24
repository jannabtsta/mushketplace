<script setup>
import { onMounted, ref } from 'vue';
import { ProductService } from '@/service/ProductService';
import { useToast } from 'primevue/usetoast';

import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';

const products = ref([]);
const toast = useToast();

onMounted(() => {
    ProductService.getProducts().then((data) => {
        products.value = data;
    });
});
</script>

<template>
    <div class="min-h-screen bg-surface-50 dark:bg-surface-950 p-6">
        <div class="max-w-6xl mx-auto card bg-white dark:bg-surface-900 shadow-md rounded-lg p-6">
            <h2 class="text-4xl font-semibold text-surface-900 dark:text-surface-0 mb-6">My Orders</h2>

            <DataTable :value="products" stripedRows responsiveLayout="scroll" class="w-full" tableStyle="min-width: 50rem">
                <Column field="id" header="Order ID" />
                <Column field="qty" header="Quantity (kg)" />
                <Column field="status" header="Status" />
                <Column field="rider_id" header="Rider's Info" />
                <Column field="rate" header="Rate" />
                <Column field="note" header="Note" />
                <Column header="Action">
                    <!--Tracking of Rider-->
                    <template #body="slotProps">
                        <Button label="Track" icon="pi pi-map-marker" size="small" severity="info" @click="toast.add({ summary: 'Tracking not implemented yet.', severity: 'info', life: 3000 })" />
                    </template>
                </Column>
            </DataTable>

            <div class="flex justify-end mt-6">
                <Button as="a" label="Back to Dashboard" icon="pi pi-arrow-left" iconPos="left" severity="secondary" class="w-full sm:w-auto" href="preorder" />
            </div>
        </div>
    </div>
</template>

<style scoped></style>
