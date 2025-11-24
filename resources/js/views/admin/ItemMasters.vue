<script setup>
import { ref, onMounted, computed } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();
const items = ref([]);
const name = ref(''); // retained but unused (could be removed safely)
const variant = ref('');
const farmer_price = ref('0');
const selling_price = ref('0');
const loading = ref(false);
const otpLoading = ref(false);
const registerLoading = ref(false);
const loginLoading = ref(false);
const searchTerm = ref('');

const loadItems = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    // Add cache-busting timestamp
    const res = await axios.get(`http://127.0.0.1:8000/api/item-masters?_t=${Date.now()}`);
    items.value = res.data;
  } catch (e) {
    console.error(e);
    if (e.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in as admin to manage item masters', life: 4000 });
    }
  }
};

onMounted(loadItems);

const createItem = async () => {
  try {
    loading.value = true;
    const payload = {
      // REMOVED name (auto-generated in backend)
      variant: variant.value,
      farmer_price: farmer_price.value,
      selling_price: selling_price.value,
    };
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    console.log('Sending payload:', payload); // DEBUG
    const res = await axios.post('http://127.0.0.1:8000/api/item-masters', payload);
    console.log('Response:', res.data); // DEBUG
    
    toast.add({ severity: 'success', summary: 'Created', detail: 'Item master created', life: 3000 });
    variant.value = '';
    farmer_price.value = '0';
    selling_price.value = '0';
    await loadItems();
  } catch (err) {
    console.error('Full error:', err); // DEBUG
    console.error('Error response:', err.response?.data); // DEBUG
    if (err.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in as admin', life: 4000 });
    } else {
      const errorMsg = err.response?.data?.message || err.response?.data?.errors || 'Failed to create item';
      toast.add({ severity: 'error', summary: 'Error', detail: JSON.stringify(errorMsg), life: 5000 });
    }
  } finally {
    loading.value = false;
  }
};

const filteredItems = computed(() => {
  if (!searchTerm.value.trim()) return items.value;
  const q = searchTerm.value.trim().toLowerCase();
  return items.value.filter(it => {
    const idMatch = String(it.id).includes(q);
    const nameMatch = (it.name || '').toLowerCase().includes(q);
    const variantMatch = (it.variant || '').toLowerCase().includes(q);
    const farmerMatch = String(it.farmer_price ?? '').toLowerCase().includes(q);
    const sellingMatch = String(it.selling_price ?? '').toLowerCase().includes(q);
    return idMatch || nameMatch || variantMatch || farmerMatch || sellingMatch;
  });
});
</script>

<template>
  <div class="p-6 max-w-3xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Item Masters</h2>

    <div class="grid grid-cols-1 gap-4 mb-6">
      <label class="font-medium">Variant <span class="text-red-500">*</span></label>
      <input v-model="variant" placeholder="Variant" class="p-2 border rounded" required />
      <label class="font-medium">Farmer Price <span class="text-red-500">*</span></label>
      <input v-model="farmer_price" type="number" class="p-2 border rounded" required />
      <label class="font-medium">Selling Price <span class="text-red-500">*</span></label>
      <input v-model="selling_price" type="number" class="p-2 border rounded" required />
      <button @click="createItem" :disabled="loading" class="bg-blue-600 text-white p-2 rounded">
        {{ loading ? 'Saving...' : 'Create' }}
      </button>
    </div>

    <!-- NEW: Search box -->
    <div class="mb-4">
      <input
        v-model="searchTerm"
        placeholder="Search Item Masters"
        class="w-full p-2 border rounded"
      />
    </div>

    <table class="w-full table-auto">
      <thead>
        <tr>
          <th class="text-left">ID</th>
          <th class="text-left">Name</th>
          <th class="text-left">Variant</th>
          <th class="text-left">Farmer Price</th>
          <th class="text-left">Selling Price</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="it in filteredItems" :key="it.id">
          <td>{{ it.id }}</td>
          <td>{{ it.name }}</td>
          <td>{{ it.variant }}</td>
          <td>{{ it.farmer_price }}</td>
          <td>{{ it.selling_price }}</td>
        </tr>
        <tr v-if="filteredItems.length === 0">
          <td colspan="5" class="p-4 text-center text-gray-500">No matches found</td>
        </tr>
      </tbody>
    </table>

    <Dialog v-model:visible="loading" modal :closable="false" header="Processing">
      <div class="flex justify-center p-6">
        <ProgressSpinner strokeWidth="4" style="width:50px;height:50px" />
      </div>
    </Dialog>
  </div>
</template>
