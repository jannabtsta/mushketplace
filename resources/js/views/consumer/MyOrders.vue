<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';


const toast = useToast();
const orders = ref([]);
const loading = ref(false);
const showProofDialog = ref(false);
const selectedOrder = ref(null);
const proofFile = ref(null);
const uploading = ref(false);
let timerInterval = null;


const activeTab = ref('active');


const loadOrders = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
   
    const res = await axios.get('http://127.0.0.1:8000/api/consumer/orders');
    orders.value = res.data;
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load orders', life: 3000 });
  } finally {
    loading.value = false;
  }
};


onMounted(() => {
  loadOrders();
  // Update timer every second
  timerInterval = setInterval(() => {
    orders.value = [...orders.value]; // Trigger reactivity
  }, 1000);
});


onUnmounted(() => {
  if (timerInterval) {
    clearInterval(timerInterval);
  }
});


const getStatusColor = (status) => {
  const colors = {
    pending: 'bg-yellow-500',
    awaiting_payment: 'bg-orange-500',
    paid: 'bg-green-500',
    assigned: 'bg-blue-500',
    delivered: 'bg-gray-500',
    cancelled: 'bg-red-500',
  };
  return colors[status] || 'bg-gray-400';
};


const getRemainingTime = (order) => {
  if (order.payment_method !== 'gcash' || order.status !== 'awaiting_payment') return null;
 
  const expiryTime = new Date(order.payment_expiry);
  const now = new Date();
  const diff = expiryTime - now;
 
  if (diff <= 0) return 'Expired';
 
  const minutes = Math.floor(diff / 60000);
  const seconds = Math.floor((diff % 60000) / 1000);
  return `${minutes}:${seconds.toString().padStart(2, '0')}`;
};


const openProofDialog = (order) => {
  selectedOrder.value = order;
  showProofDialog.value = true;
};


const handleFileUpload = (event) => {
  proofFile.value = event.target.files[0];
};


const uploadProof = async () => {
  if (!proofFile.value) {
    toast.add({ severity: 'warn', summary: 'Warning', detail: 'Please select a proof of payment', life: 3000 });
    return;
  }
 
  try {
    uploading.value = true;
    const formData = new FormData();
    formData.append('proof_of_payment', proofFile.value);
    formData.append('order_id', selectedOrder.value.id);
   
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
   
    await axios.post('http://127.0.0.1:8000/api/consumer/upload-proof', formData, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
   
    toast.add({ severity: 'success', summary: 'Success', detail: 'Proof of payment uploaded', life: 3000 });
    showProofDialog.value = false;
    proofFile.value = null;
    await loadOrders();
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to upload proof', life: 3000 });
  } finally {
    uploading.value = false;
  }
};


const filteredOrders = () => {
  switch (activeTab.value) {
    case 'active':
      return orders.value.filter(o => ['pending', 'awaiting_payment', 'paid', 'assigned'].includes(o.status));
    case 'completed':
      return orders.value.filter(o => o.status === 'delivered');
    case 'cancelled':
      return orders.value.filter(o => o.status === 'cancelled');
    default:
      return orders.value;
  }
};
</script>


<template>
  <div class="p-6 max-w-6xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6">My Orders</h2>
   
    <!-- Tabs -->
    <div class="flex gap-2 mb-6 border-b">
      <button @click="activeTab = 'active'" :class="['px-4 py-2 font-semibold', activeTab === 'active' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Active Orders
      </button>
      <button @click="activeTab = 'completed'" :class="['px-4 py-2 font-semibold', activeTab === 'completed' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Completed
      </button>
      <button @click="activeTab = 'cancelled'" :class="['px-4 py-2 font-semibold', activeTab === 'cancelled' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Cancelled
      </button>
    </div>
   
    <div v-if="loading" class="text-center py-8">Loading...</div>
   
    <div v-else-if="filteredOrders().length === 0" class="text-center py-8 text-gray-500">
      No orders in this category
    </div>
   
    <div v-else class="space-y-4">
      <div v-for="order in filteredOrders()" :key="order.id" class="border rounded-lg p-4 shadow-sm">
        <div class="flex justify-between items-start mb-3">
          <div>
            <h3 class="font-bold text-lg">Order #{{ order.id }}</h3>
            <p class="text-sm text-gray-600">{{ new Date(order.created_at).toLocaleString() }}</p>
          </div>
          <span :class="['px-3 py-1 rounded-full text-white text-sm', getStatusColor(order.status)]">
            {{ order.status.replace('_', ' ').toUpperCase() }}
          </span>
        </div>
       
        <div class="grid grid-cols-2 gap-4 mb-3">
          <div>
            <p class="text-sm text-gray-600">Payment Method</p>
            <p class="font-semibold">{{ order.payment_method.toUpperCase() }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Total Amount</p>
            <p class="font-semibold">₱{{ parseFloat(order.total_amount).toFixed(2) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Delivery Charge</p>
            <p class="font-semibold">₱{{ parseFloat(order.delivery_charge).toFixed(2) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Grand Total</p>
            <p class="font-bold text-lg">₱{{ (parseFloat(order.total_amount) + parseFloat(order.delivery_charge)).toFixed(2) }}</p>
          </div>
        </div>
       
        <div v-if="order.status === 'awaiting_payment' && order.payment_method === 'gcash'" class="bg-orange-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-orange-800 mb-2">
            ⏰ Time remaining: {{ getRemainingTime(order) }}
          </p>
          <p class="text-xs text-orange-700">Please complete payment within 15 minutes or your order will be cancelled.</p>
         
          <div v-if="order.qr_code_url" class="mt-3">
            <p class="text-sm font-semibold mb-2">Scan QR Code to Pay:</p>
            <img :src="order.qr_code_url" alt="GCash QR Code" class="w-48 h-48 border rounded" />
          </div>
         
          <button @click="openProofDialog(order)" class="mt-3 bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
            Upload Proof of Payment
          </button>
        </div>
       
        <div v-if="order.status === 'assigned' && order.rider" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-1">🚴 Rider Assigned</p>
          <p class="text-sm">{{ order.rider.name }} - {{ order.rider.contact }}</p>
          <p class="text-xs text-blue-700">Vehicle: {{ order.rider.vehicle_type }}</p>
        </div>
       
        <div v-if="order.payment_method === 'cod' && order.status === 'pending'" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-1">💵 Cash on Delivery</p>
          <p class="text-xs text-blue-700">Your order is being processed. Payment will be collected upon delivery.</p>
        </div>
       
        <details class="mt-3">
          <summary class="cursor-pointer font-semibold text-sm text-gray-700">Order Items</summary>
          <div class="mt-2 space-y-2">
            <div v-for="item in order.items" :key="item.id" class="flex justify-between text-sm border-b pb-2">
              <span>{{ item.name }} ({{ item.variant }}) x{{ item.quantity }}</span>
              <span class="font-semibold">₱{{ (parseFloat(item.price) * item.quantity).toFixed(2) }}</span>
            </div>
          </div>
        </details>
      </div>
    </div>
   
    <!-- Proof Upload Dialog -->
    <div v-if="showProofDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-xl font-bold mb-4">Upload Proof of Payment</h3>
        <p class="text-sm text-gray-600 mb-4">Order #{{ selectedOrder?.id }}</p>
       
        <input type="file" @change="handleFileUpload" accept="image/*" class="mb-4 w-full" />
       
        <div class="flex gap-2">
          <button @click="uploadProof" :disabled="uploading" class="flex-1 bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 disabled:bg-gray-400">
            {{ uploading ? 'Uploading...' : 'Upload & Proceed' }}
          </button>
          <button @click="showProofDialog = false" class="flex-1 bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700">
            Cancel
          </button>
        </div>
      </div>
    </div>
  </div>
</template>


<style scoped>
/* Add any component-specific styles here */
</style>







<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';


const toast = useToast();
const orders = ref([]);
const loading = ref(false);
const showProofDialog = ref(false);
const selectedOrder = ref(null);
const proofFile = ref(null);
const uploading = ref(false);
let timerInterval = null;


const activeTab = ref('active');


const loadOrders = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
   
    const res = await axios.get('http://127.0.0.1:8000/api/consumer/orders');
    orders.value = res.data;
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load orders', life: 3000 });
  } finally {
    loading.value = false;
  }
};


onMounted(() => {
  loadOrders();
  // Update timer every second
  timerInterval = setInterval(() => {
    orders.value = [...orders.value]; // Trigger reactivity
  }, 1000);
});


onUnmounted(() => {
  if (timerInterval) {
    clearInterval(timerInterval);
  }
});


const getStatusColor = (status) => {
  const colors = {
    pending: 'bg-yellow-500',
    awaiting_payment: 'bg-orange-500',
    paid: 'bg-green-500',
    assigned: 'bg-blue-500',
    delivered: 'bg-gray-500',
    cancelled: 'bg-red-500',
  };
  return colors[status] || 'bg-gray-400';
};


const getRemainingTime = (order) => {
  if (order.payment_method !== 'gcash' || order.status !== 'awaiting_payment') return null;
 
  const expiryTime = new Date(order.payment_expiry);
  const now = new Date();
  const diff = expiryTime - now;
 
  if (diff <= 0) return 'Expired';
 
  const minutes = Math.floor(diff / 60000);
  const seconds = Math.floor((diff % 60000) / 1000);
  return `${minutes}:${seconds.toString().padStart(2, '0')}`;
};


const openProofDialog = (order) => {
  selectedOrder.value = order;
  showProofDialog.value = true;
};


const handleFileUpload = (event) => {
  proofFile.value = event.target.files[0];
};


const uploadProof = async () => {
  if (!proofFile.value) {
    toast.add({ severity: 'warn', summary: 'Warning', detail: 'Please select a proof of payment', life: 3000 });
    return;
  }
 
  try {
    uploading.value = true;
    const formData = new FormData();
    formData.append('proof_of_payment', proofFile.value);
    formData.append('order_id', selectedOrder.value.id);
   
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
   
    await axios.post('http://127.0.0.1:8000/api/consumer/upload-proof', formData, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
   
    toast.add({ severity: 'success', summary: 'Success', detail: 'Proof of payment uploaded', life: 3000 });
    showProofDialog.value = false;
    proofFile.value = null;
    await loadOrders();
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to upload proof', life: 3000 });
  } finally {
    uploading.value = false;
  }
};


const filteredOrders = () => {
  switch (activeTab.value) {
    case 'active':
      return orders.value.filter(o => ['pending', 'awaiting_payment', 'paid', 'assigned'].includes(o.status));
    case 'completed':
      return orders.value.filter(o => o.status === 'delivered');
    case 'cancelled':
      return orders.value.filter(o => o.status === 'cancelled');
    default:
      return orders.value;
  }
};
</script>


<template>
  <div class="p-6 max-w-6xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6">My Orders</h2>
   
    <!-- Tabs -->
    <div class="flex gap-2 mb-6 border-b">
      <button @click="activeTab = 'active'" :class="['px-4 py-2 font-semibold', activeTab === 'active' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Active Orders
      </button>
      <button @click="activeTab = 'completed'" :class="['px-4 py-2 font-semibold', activeTab === 'completed' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Completed
      </button>
      <button @click="activeTab = 'cancelled'" :class="['px-4 py-2 font-semibold', activeTab === 'cancelled' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Cancelled
      </button>
    </div>
   
    <div v-if="loading" class="text-center py-8">Loading...</div>
   
    <div v-else-if="filteredOrders().length === 0" class="text-center py-8 text-gray-500">
      No orders in this category
    </div>
   
    <div v-else class="space-y-4">
      <div v-for="order in filteredOrders()" :key="order.id" class="border rounded-lg p-4 shadow-sm">
        <div class="flex justify-between items-start mb-3">
          <div>
            <h3 class="font-bold text-lg">Order #{{ order.id }}</h3>
            <p class="text-sm text-gray-600">{{ new Date(order.created_at).toLocaleString() }}</p>
          </div>
          <span :class="['px-3 py-1 rounded-full text-white text-sm', getStatusColor(order.status)]">
            {{ order.status.replace('_', ' ').toUpperCase() }}
          </span>
        </div>
       
        <div class="grid grid-cols-2 gap-4 mb-3">
          <div>
            <p class="text-sm text-gray-600">Payment Method</p>
            <p class="font-semibold">{{ order.payment_method.toUpperCase() }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Total Amount</p>
            <p class="font-semibold">₱{{ parseFloat(order.total_amount).toFixed(2) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Delivery Charge</p>
            <p class="font-semibold">₱{{ parseFloat(order.delivery_charge).toFixed(2) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Grand Total</p>
            <p class="font-bold text-lg">₱{{ (parseFloat(order.total_amount) + parseFloat(order.delivery_charge)).toFixed(2) }}</p>
          </div>
        </div>
       
        <div v-if="order.status === 'awaiting_payment' && order.payment_method === 'gcash'" class="bg-orange-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-orange-800 mb-2">
            ⏰ Time remaining: {{ getRemainingTime(order) }}
          </p>
          <p class="text-xs text-orange-700">Please complete payment within 15 minutes or your order will be cancelled.</p>
         
          <div v-if="order.qr_code_url" class="mt-3">
            <p class="text-sm font-semibold mb-2">Scan QR Code to Pay:</p>
            <img :src="order.qr_code_url" alt="GCash QR Code" class="w-48 h-48 border rounded" />
          </div>
         
          <button @click="openProofDialog(order)" class="mt-3 bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
            Upload Proof of Payment
          </button>
        </div>
       
        <div v-if="order.status === 'assigned' && order.rider" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-1">🚴 Rider Assigned</p>
          <p class="text-sm">{{ order.rider.name }} - {{ order.rider.contact }}</p>
          <p class="text-xs text-blue-700">Vehicle: {{ order.rider.vehicle_type }}</p>
        </div>
       
        <div v-if="order.payment_method === 'cod' && order.status === 'pending'" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-1">💵 Cash on Delivery</p>
          <p class="text-xs text-blue-700">Your order is being processed. Payment will be collected upon delivery.</p>
        </div>
       
        <details class="mt-3">
          <summary class="cursor-pointer font-semibold text-sm text-gray-700">Order Items</summary>
          <div class="mt-2 space-y-2">
            <div v-for="item in order.items" :key="item.id" class="flex justify-between text-sm border-b pb-2">
              <span>{{ item.name }} ({{ item.variant }}) x{{ item.quantity }}</span>
              <span class="font-semibold">₱{{ (parseFloat(item.price) * item.quantity).toFixed(2) }}</span>
            </div>
          </div>
        </details>
      </div>
    </div>
   
    <!-- Proof Upload Dialog -->
    <div v-if="showProofDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-xl font-bold mb-4">Upload Proof of Payment</h3>
        <p class="text-sm text-gray-600 mb-4">Order #{{ selectedOrder?.id }}</p>
       
        <input type="file" @change="handleFileUpload" accept="image/*" class="mb-4 w-full" />
       
        <div class="flex gap-2">
          <button @click="uploadProof" :disabled="uploading" class="flex-1 bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 disabled:bg-gray-400">
            {{ uploading ? 'Uploading...' : 'Upload & Proceed' }}
          </button>
          <button @click="showProofDialog = false" class="flex-1 bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700">
            Cancel
          </button>
        </div>
      </div>
    </div>
  </div>
</template>


<style scoped>
/* Add any component-specific styles here */
</style>
