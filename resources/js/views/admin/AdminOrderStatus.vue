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
        // Example: ensure each product has consumer and farmer info for demo
        products.value = data.map((p) => ({
            ...p,
            consumer: p.consumer || `Consumer ${p.id}`,
            farmer: p.farmer || `Farmer ${p.id}`,
            status: p.status || 'Pending'
        }));
    });
});

function toggleStatus(order) {
    // Simple toggle demo between Packed and Out for Delivery
    if (order.status === 'Packed') {
        order.status = 'Out for Delivery';
    } else if (order.status === 'Out for Delivery') {
        order.status = 'Delivered';
    } else {
        order.status = 'Packed';
    }

    toast.add({
        severity: 'info',
        summary: 'Status Updated',
        detail: `Order #${order.id} status changed to ${order.status}`,
        life: 3000
    });
}
</script>

<template>
    <div class="p-6 bg-surface-50 dark:bg-surface-950 min-h-screen">
        <div class="card p-6 bg-white dark:bg-surface-900 rounded shadow-md">
            <div class="font-semibold text-4xl mb-4 text-surface-900 dark:text-surface-0">My Orders</div>

            <DataTable :value="products" stripedRows tableStyle="min-width: 50rem" responsiveLayout="scroll">
                <Column field="id" header="Order ID" />
                <Column field="consumer" header="Consumer" />
                <Column field="farmer" header="Farmer" />
                <Column field="qty" header="Quantity (kg)" />
                <Column field="status" header="Status" />
                <Column field="rider_id" header="Rider's ID" />

                <Column header="Action" :style="{ minWidth: '140px' }">
                    <template #body="slotProps">
                        <Button
                            :label="slotProps.data.status === 'Packed' ? 'Mark Out for Delivery' : slotProps.data.status === 'Out for Delivery' ? 'Mark Delivered' : 'Mark Packed'"
                            :severity="slotProps.data.status === 'Packed' ? 'warning' : slotProps.data.status === 'Out for Delivery' ? 'info' : 'success'"
                            size="small"
                            @click="toggleStatus(slotProps.data)"
                        />
                    </template>
                </Column>

                <Column field="rate" header="Rate" />
                <Column field="note" header="Note" />
            </DataTable>
        </div>

        <div class="flex justify-between items-center mt-6">
            <Button as="a" label="Back to Dashboard" href="adminorderreceived" />
        </div>
    </div>
</template>
