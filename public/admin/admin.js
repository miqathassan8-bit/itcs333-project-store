const API_BASE = '/api/admin';

document.getElementById('productForm').addEventListener('submit', saveProduct);
document.getElementById('clearBtn').addEventListener('click', clearForm);

loadProducts();
loadSales();

function showMessage(text) {
  const msg = document.getElementById('message');
  msg.textContent = text;
  msg.style.display = 'block';
}

function clearForm() {
  document.getElementById('productId').value = '';
  document.getElementById('categoryId').value = '';
  document.getElementById('name').value = '';
  document.getElementById('price').value = '';
  document.getElementById('stock').value = '';
  document.getElementById('saveBtn').textContent = 'Add Product';
}

function getFormData() {
  const data = {
    category_id: parseInt(document.getElementById('categoryId').value),
    name: document.getElementById('name').value.trim(),
    price: parseFloat(document.getElementById('price').value),
    stock: parseInt(document.getElementById('stock').value)
  };
  if (!data.name || isNaN(data.category_id) || isNaN(data.price) || isNaN(data.stock)) {
    alert('Please fill all fields correctly.');
    return null;
  }
  return data;
}

async function loadProducts() {
  const tbody = document.getElementById('productRows');
  try {
    let response = await apiFetch('/api/catalog/products');
    if (!response) return;
    let result = await response.json();
    tbody.innerHTML = '';
    if (!result.data || result.data.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6">No products.</td></tr>';
      return;
    }
    result.data.forEach(p => {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td>${p.id}</td>
        <td>${p.category_id}</td>
        <td>${escapeHtml(p.name)}</td>
        <td>${parseFloat(p.price).toFixed(2)}</td>
        <td>${p.stock}</td>
        <td>
          <button data-id="${p.id}" data-category="${p.category_id}" data-name="${escapeHtml(p.name)}" data-price="${p.price}" data-stock="${p.stock}" onclick="editProduct(this)">Edit</button>
          <button onclick="deleteProduct(${p.id})">Delete</button>
        </td>
      `;
      tbody.appendChild(tr);
    });
  } catch (error) {
    console.log('Error loading products:', error);
  }
}

function editProduct(btn) {
  document.getElementById('productId').value = btn.dataset.id;
  document.getElementById('categoryId').value = btn.dataset.category;
  document.getElementById('name').value = btn.dataset.name;
  document.getElementById('price').value = btn.dataset.price;
  document.getElementById('stock').value = btn.dataset.stock;
  document.getElementById('saveBtn').textContent = 'Update Product';
}

function saveProduct(e) {
  e.preventDefault();
  if (document.getElementById('productId').value === '') {
    addProduct();
  } else {
    updateProduct();
  }
}

async function addProduct() {
  const data = getFormData();
  if (!data) return;
  try {
    let response = await apiFetch(API_BASE + '/products', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data)
    });
    if (!response) return;
    if (response.status === 201) {
      showMessage('Product added');
      clearForm();
      loadProducts();
    } else if (response.status === 403 || response.status === 401) {
      alert('You must login as admin.');
    } else {
      alert('Could not add product.');
    }
  } catch (error) {
    console.log('Error adding product:', error);
    alert('Network error.');
  }
}

async function updateProduct() {
  const data = getFormData();
  if (!data) return;
  const id = document.getElementById('productId').value;
  try {
    let response = await apiFetch(API_BASE + '/products/' + id, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data)
    });
    if (!response) return;
    if (response.status === 200) {
      showMessage('Product updated');
      clearForm();
      loadProducts();
    } else if (response.status === 403 || response.status === 401) {
      alert('You must login as admin.');
    } else {
      alert('Could not update product.');
    }
  } catch (error) {
    console.log('Error updating product:', error);
    alert('Network error.');
  }
}

async function deleteProduct(id) {
  if (!confirm('Delete this product?')) return;
  try {
    let response = await apiFetch(API_BASE + '/products/' + id, { method: 'DELETE' });
    if (!response) return;
    if (response.status === 200) {
      showMessage('Product deleted');
      loadProducts();
    } else if (response.status === 403 || response.status === 401) {
      alert('You must login as admin.');
    } else {
      alert('Could not delete product.');
    }
  } catch (error) {
    console.log('Error deleting product:', error);
    alert('Network error.');
  }
}

async function loadSales() {
  const tbody = document.getElementById('salesRows');
  try {
    let response = await apiFetch(API_BASE + '/reports/sales');
    if (!response) return;
    if (response.status !== 200) {
      tbody.innerHTML = '<tr><td colspan="4">Login as admin to see the report.</td></tr>';
      return;
    }
    let result = await response.json();
    document.getElementById('revenue').textContent = parseFloat(result.revenue).toFixed(2);
    tbody.innerHTML = '';
    result.data.forEach(o => {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td>${o.order_id}</td>
        <td>${o.user_id}</td>
        <td>${parseFloat(o.total).toFixed(2)}</td>
        <td>${escapeHtml(o.created_at)}</td>
      `;
      tbody.appendChild(tr);
    });
  } catch (error) {
    console.log('Error loading sales:', error);
  }
}