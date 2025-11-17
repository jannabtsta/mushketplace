<script setup>
import { ref, onMounted, watch, computed } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();

const qty = ref('');
const selectedItemId = ref(null);
const selectedFarmerId = ref(null);
const total_sales = ref(0);
const items = ref([]);
const farmers = ref([]);
const loading = ref(false);

const loadOptions = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const [itemsRes, farmersRes] = await Promise.all([
      axios.get('http://127.0.0.1:8000/api/item-masters'),
      // load farmer details (admin Add Farmer writes to farmer-details)
      axios.get('http://127.0.0.1:8000/api/farmer-details'),
    ]);
    items.value = itemsRes.data;
    farmers.value = farmersRes.data;
  } catch (error) {
    console.error('Failed to load options', error);
  }
};

onMounted(() => {
  loadOptions();
});

const selectedItem = computed(() => items.value.find(i => i.id === Number(selectedItemId.value)));

watch([qty, selectedItemId], () => {
  const q = parseFloat(qty.value) || 0;
  // prefer SELLING price for reflected price, fallback to farmer_price only if needed
  const price = selectedItem.value
    ? parseFloat(selectedItem.value.selling_price || selectedItem.value.farmer_price || 0)
    : 0;
  total_sales.value = (q * price).toFixed(2);
});

const addStock = async () => {
  try {
    loading.value = true;
    const payload = {
      qty: qty.value,
      item_id: selectedItemId.value,
      farmer_id: selectedFarmerId.value,
    };

    const response = await axios.post('http://127.0.0.1:8000/api/stocks', payload);

    toast.add({ severity: 'success', summary: 'Success', detail: response.data.message, life: 3000 });
    // Reset inputs
    qty.value = '';
    selectedItemId.value = null;
    selectedFarmerId.value = null;
    total_sales.value = 0;
  } catch (error) {
    if (error.response?.status === 422) {
      toast.add({
        severity: 'error',
        summary: 'Validation Error',
        detail: Object.values(error.response.data.errors).flat().join(', '),
        life: 4000,
      });
    } else {
      toast.add({
        severity: 'error',
        summary: 'Error',
        detail: 'Failed to add stock. Please try again.',
        life: 4000,
      });
    }
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Add Stock</h2>

    <div class="space-y-4">
      <div>
        <label class="block text-gray-700 font-medium mb-2">Item Variant</label>
        <select v-model="selectedItemId" class="w-full p-2 border rounded-md">
          <option value="" disabled>Select variant</option>
          <!-- show SELLING price instead of farmer price -->
          <option v-for="item in items" :key="item.id" :value="item.id">
            {{ item.variant || item.name }} - ₱{{ item.selling_price }}
          </option>
        </select>
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Farmer</label>
        <select v-model="selectedFarmerId" class="w-full p-2 border rounded-md">
          <option value="" disabled>Select farmer (optional)</option>
          <option v-for="f in farmers" :key="f.id" :value="f.id">{{ f.business_name || f.id }}</option>
        </select>
        <div class="mt-2 flex gap-2">
          <button @click="$router.push('/admin/farmer-details/add')" type="button" class="text-sm text-blue-600">Add Farmer Detail</button>
        </div>
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Quantity (kg)</label>
        <input v-model="qty" type="number" class="w-full p-2 border rounded-md" placeholder="Enter quantity" />
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Total Sales (₱)</label>
        <input :value="total_sales" readonly type="text" class="w-full p-2 border rounded-md bg-gray-100" />
      </div>

    <!--<div>
        <label class="block text-gray-700 font-medium mb-2">Farmer ID</label>
        <input v-model="farmer_id" type="number" class="w-full p-2 border rounded-md" placeholder="Enter farmer ID" />
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Item ID</label>
        <input v-model="item_id" type="number" class="w-full p-2 border rounded-md" placeholder="Enter item ID" />
      </div> -->

      <button
        :disabled="loading"
        @click="addStock"
        class="w-full bg-green-600 text-white font-semibold py-2 rounded-md hover:bg-green-700 disabled:bg-gray-400"
      >
        {{ loading ? 'Saving...' : 'Add Stock' }}
      </button>
    </div>
  </div>
</template>
