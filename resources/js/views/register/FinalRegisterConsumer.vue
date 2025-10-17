<template> 
  <div class="registration-container">
    <h2>Consumer Registration</h2>

    <form @submit.prevent="submitConsumer">
      <div>
        <label>Delivery Address:</label>
        <input type="text" v-model="form.delivery_address" required />
      </div>
      <button type="submit">Register as Consumer</button>
    </form>

    <div v-if="errors.length">
      <h4>Errors:</h4>
      <ul>
        <li v-for="(err, index) in errors" :key="index">{{ err }}</li>
      </ul>
    </div>

    <div v-if="successMessage">
      <p>{{ successMessage }}</p>
    </div>
  </div>
</template>

<script>
import axios from "axios";
import { ref } from "vue";
import { useRouter } from "vue-router";

export default {
  setup() {
    const router = useRouter();
    const form = ref({
      delivery_address: "",
    });

    const errors = ref([]);
    const successMessage = ref("");

    const submitConsumer = async () => {
      console.log("🚀 Submitting consumer form:", form.value);
      errors.value = [];
      successMessage.value = "";

      try {
        const token = localStorage.getItem("token");

        const response = await axios.post(
          "http://127.0.0.1:8000/api/final-register-consumer",
          { delivery_address: form.value.delivery_address },
          {
            headers: {
              Authorization: `Bearer ${token}`,
            },
          }
        );

        console.log("✅ Consumer registered:", response.data);
        successMessage.value = response.data.message;

        // ✅ Redirect after success
        setTimeout(() => {
          router.push({ name: "preorder" });
        }, 1200);

      } catch (err) {
        console.error("❌ Error submitting consumer registration:", err.response?.data || err);
        if (err.response?.status === 401) {
          errors.value = ["You are not authenticated. Please register again."];
        } else if (err.response?.status === 422) {
          errors.value = Object.values(err.response.data.errors).flat();
        } else {
          errors.value = [err.response?.data?.message || "An error occurred."];
        }
      }
    };

    return { form, errors, successMessage, submitConsumer };
  },
};
</script>

<style scoped>
.registration-container {
  max-width: 400px;
  margin: 2rem auto;
  padding: 1rem;
  border: 1px solid #ccc;
  border-radius: 8px;
}
form div {
  margin-bottom: 0.5rem;
}
button {
  padding: 0.5rem 1rem;
  cursor: pointer;
}
</style>
