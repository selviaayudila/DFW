<!-- sidebar.php -->
<aside class="main-sidebar sidebar-dark-navy elevation-4" style="position: fixed; top: 0; left: 0; height: 100vh;">
  <!-- Brand Logo -->
  <a href="#" class="brand-link">
    <img src="dist/img/logo-dfw.png" 
         alt="Logo" 
         class="brand-image">
    <span class="brand-text font-weight-light">Workflow Management</span>
  </a>

  <!-- Sidebar -->
  <div class="sidebar">
    <!-- Sidebar Menu -->
    <nav class="mt-3">
      <ul class="nav nav-pills nav-sidebar flex-column" role="menu">
        <!-- Upload Menu -->
        <li class="nav-item">
          <a href="index.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
            <i class="nav-icon fas fa-upload"></i>
            <p>Workflow Upload</p>
          </a>
        </li>

        <!-- Delete Menu -->
        <li class="nav-item">
          <a href="delete.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'delete.php' ? 'active' : ''; ?>">
            <i class="nav-icon fas fa-trash-alt"></i>
            <p>Workflow Delete</p>
          </a>
        </li>
      </ul>
    </nav>
    <!-- /.sidebar-menu -->
  </div>
  <!-- /.sidebar -->
</aside>



<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">


<style>
  .sidebar-dark-navy {
    background-color: #001f3f !important; /* Navy blue */
  }

  .nav-sidebar .nav-link {
    color: white !important; /* Default text color: white */
  }

  .nav-sidebar .nav-link.active {
    background-color: white !important; /* Background when active */
    color: black !important; /* Text when active */
  }

  .nav-sidebar .nav-link:hover {
    background-color: rgba(255, 255, 255, 0.2) !important; /* Hover effect */
    color: white !important;
  }

  /* ===== Brand Logo Fix ===== */
  .brand-link {
    display: flex !important;
    align-items: center !important;  
    justify-content: flex-start !important;
    padding: 0.75rem 1rem; 
    color: white !important;
  }

  .brand-image {
    width: 50px;
    height: 28px;
    object-fit: contain;  
    margin-right: 10px;
    background: transparent !important;
    border-radius: 50%; 
  }

  .brand-text {
    font-size: 1rem;
    font-weight: 500;
  }
</style>
