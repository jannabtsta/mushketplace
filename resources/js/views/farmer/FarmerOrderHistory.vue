<script setup>
import { ref, onMounted } from 'vue';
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
            <h2 class="text-2xl font-semibold text-surface-900 dark:text-surface-0 mb-6">My Orders</h2>

            <DataTable :value="products" stripedRows responsiveLayout="scroll" class="w-full" tableStyle="min-width: 50rem">
                <Column field="id" header="Stock ID" />
                <Column field="qty" header="Quantity (kg)" />
                <Column field="timestamp" header="Placed At" />
                <Column field="status" header="Status" />
                <Column field="rider_id" header="Rider's Info" />
                <Column field="rate" header="Rate" />
                <Column field="note" header="Note" />
            </DataTable>

            <div class="flex justify-end mt-6">
                <Button as="a" label="Back to Dashboard" icon="pi pi-arrow-left" iconPos="left" severity="secondary" class="w-full sm:w-auto" href="orderpost" />
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Scoped styles if needed */
</style>
