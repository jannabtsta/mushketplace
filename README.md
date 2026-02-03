# Mushketplace

A web-based e-commerce platform connecting oyster mushroom farmers with consumers.

## Technologies
- Laravel
- Vue.js
- MySQL

## Key Features (by role)

- **Consumer**
  - Browse inventory, pre-order, and manage carts: [resources/js/views/consumer/PreOrder.vue](resources/js/views/consumer/PreOrder.vue)
  - Track orders and view proofs: [resources/js/views/consumer/MyOrders.vue](resources/js/views/consumer/MyOrders.vue)
- **Admin**
  - Dashboard and inventory: [resources/js/views/admin/AdminHome.vue](resources/js/views/admin/AdminHome.vue), [resources/js/views/admin/AddStock.vue](resources/js/views/admin/AddStock.vue)
  - Manage farmers: [resources/js/views/admin/AddFarmerDetail.vue](resources/js/views/admin/AddFarmerDetail.vue)
  - Item masters CRUD: [resources/js/views/admin/ItemMasters.vue](resources/js/views/admin/ItemMasters.vue)
  - Order lifecycle & status updates: [resources/js/views/admin/AdminOrderStatus.vue](resources/js/views/admin/AdminOrderStatus.vue)
  - Payment verification (GCash): [resources/js/views/admin/GcashPending.vue](resources/js/views/admin/GcashPending.vue)
  - User/rider/admin management: [resources/js/views/admin/AdminPeople.vue](resources/js/views/admin/AdminPeople.vue), [resources/js/views/admin/ManageRiders.vue](resources/js/views/admin/ManageRiders.vue), [resources/js/views/admin/AdminsManagement.vue](resources/js/views/admin/AdminsManagement.vue)
- **Rider**
  - Assigned orders, status updates, invoices: [resources/js/views/rider/RiderDashboard.vue](resources/js/views/rider/RiderDashboard.vue)
- **Shared**
  - Floating chat (consumer/rider/admin): [resources/js/components/FloatingChat.vue](resources/js/components/FloatingChat.vue)
## My Role
Focused on backend development, database operations, and front-end integration.

## Screenshots

### Login Page
![Login Page](screenshots/login.png)

### Homepage
![Homepage Page](screenshots/homepage.png)

### Consumer
![Preordering](screenshots/preordering.png)
![Consumer Order Tracking](screenshots/consumerordertrackingpage.png)

### Admin
![Admin Stock Management](screenshots/adminstockmanagement.png)
![Admin Order Status Page](screenshots/adminorderstatuspage.png)

### Rider
![Rider Dashboard](screenshots/riderdashboard.png)