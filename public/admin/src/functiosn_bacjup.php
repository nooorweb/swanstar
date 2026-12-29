<?php
include_once 'config.php';

// $login_user_name = '';
if (isset($_SESSION['user_id'])) {
  $stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
  $stmt->bind_param('i',  $_SESSION['user_id']);
  $stmt->execute();
  $result = $stmt->get_result();
  if ($row = $result->fetch_assoc()) {
    $login_user_name = htmlspecialchars($row['username']);
  }
  $stmt->close();
}


function head()
{
  global $login_user_name;
  echo '<!DOCTYPE html>
    <html lang="en">
  <head>
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Admin Panel</title>
    <!-- plugins:css -->
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/feather/feather.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/mdi/css/materialdesignicons.min.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/font-awesome/css/font-awesome.min.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/typicons/typicons.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/simple-line-icons/css/simple-line-icons.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/css/vendor.bundle.base.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/bootstrap-datepicker/bootstrap-datepicker.min.css">
    <!-- endinject -->
    <!-- Plugin css for this page -->
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/datatables.net-bs4/dataTables.bootstrap4.css">
    <link rel="stylesheet" type="text/css" href="' . BASE_URL . '/assets/js/select.dataTables.min.css">
    <!-- End plugin css for this page -->
    <!-- inject:css -->
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/style.css">
    <!-- endinject -->
    <link rel="shortcut icon" href="' . BASE_URL . '/assets/images/favicon.png" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>

  </head>
  <body class="with-welcome-text">
    <div class="container-scroller">
      <!-- partial:partials/_navbar.html -->
      <nav class="navbar navbar-dark bg-dark default-layout col-lg-12 col-12 p-0 fixed-top d-flex align-items-top flex-row border-bottom">
        <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-start" style="background-color: #1E283D;">
          <div class="me-3"> 
            <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-bs-toggle="minimize">
              <span class="icon-menu" style="color:white;"></span>
            </button>
          </div>
          <div>
            <a class="navbar-brand brand-logo" href="' . BASE_URL . '">
              <img src="' . BASE_URL . 'assets/images/logo.jpg" alt="logo"  style="width: 100px !important;height: 80px;" />
            </a>
            <a class="navbar-brand brand-logo-mini" href="' . BASE_URL . '">
              <img src="' . BASE_URL . 'assets/images/logo.jpg" alt="logo" />
            </a>
          </div>
        </div>
        <div class="navbar-menu-wrapper d-flex align-items-top">
          <ul class="navbar-nav">
            <li class="nav-item fw-semibold d-none d-lg-block ms-0">
              <h1 class="welcome-text">Good Morning, <span class="text-black fw-bold">Admin</span></h1>
              <h3 class="welcome-sub-text">Manage Your Application.</h3>
            </li>
          </ul>
          <ul class="navbar-nav ms-auto">
            
            <li class="nav-item dropdown d-none d-lg-block user-dropdown">
              <a class="nav-link text-light" id="UserDropdown" href="#" data-bs-toggle="dropdown" aria-expanded="false">
                <img class="img-xs rounded-circle" src="' . BASE_URL . 'assets/images/faces/face8.jpg" alt="Profile image"> </a>
              <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="UserDropdown">
                <div class="dropdown-header text-center">
                  <img class="img-md rounded-circle" src="assets/images/faces/face8.jpg" alt="Profile image">
                  <p class="mb-1 mt-3 fw-semibold">' .  $login_user_name . '</p>
                </div>
                <a href="pages/profile/profile.php" class="dropdown-item"><i class="dropdown-item-icon mdi mdi-account-outline text-primary me-2"></i> My Profile </a>
                <a class="dropdown-item"><i class="dropdown-item-icon mdi mdi-message-text-outline text-primary me-2"></i> Messages</a>
                <a class="dropdown-item"><i class="dropdown-item-icon mdi mdi-calendar-check-outline text-primary me-2"></i> Activity</a>
                <a class="dropdown-item"><i class="dropdown-item-icon mdi mdi-help-circle-outline text-primary me-2"></i> FAQ</a>
                <a href="' . BASE_URL . '../login/logout.php" class="dropdown-item"><i class="dropdown-item-icon mdi mdi-power text-primary me-2"></i>Sign Out</a>
              </div>
            </li>
          </ul>
          <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-bs-toggle="offcanvas">
            <span class="mdi mdi-menu"></span>
          </button>
        </div>
      </nav>
      <!-- partial -->
      <div class="container-fluid page-body-wrapper">
        <!-- partial:partials/_sidebar.html -->
        <nav class="sidebar sidebar-offcanvas " id="sidebar" style="background-color: #1E283D;">
          <ul class="nav">
            <li class="nav-item">
              <a class="nav-link text-light" href="index.html">
                <i class="mdi mdi-grid-large menu-icon"></i>
                <span class="menu-title">Dashboard</span>
              </a>
            </li>
            <li class="nav-item nav-category">Elements</li>
            <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/user-management.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">User Managment</span>
              </a>
            </li>
            
             <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/add_remove_merchant.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">Merchant</span>
              </a>
            </li>
              <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/user_ban.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">User Ban Managment</span>
              </a>
            </li>
              </li>
              <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/badges_management.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">badges_management.php</span>
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/merchant.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">Merchant Managment</span>
              </a>
            </li>
               <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/gifting.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">gifting.php</span>
              </a>
            </li>
                 <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/withram.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">widthdrwa user.php</span>
              </a>
            </li>
             <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/mal.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">mall.php</span>
              </a>
            </li>
              <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/vip.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">vip.php</span>
              </a>
            </li>
            </li>
              <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/create_user.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">create amdin php</span>
              </a>
            </li>

<li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/level.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">level.php</span>
              </a>
            </li>
               </li>
                 <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/paymenets.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">add payments methdis</span>
              </a>
            </li>
 </li>
               <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/widthdrwa.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">widthdrwa.php</span>
              </a>
            </li>

            <li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/rooms.php">
                <i class="menu-icon mdi mdi-door"></i>
                <span class="menu-title">Room Managment</span>
              </a>
            </li>
             <li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/adminmessagesend.php">
                <i class="menu-icon mdi mdi-door"></i>
                <span class="menu-title">            adminmessagesend.php
</span>
              </a>
            </li>
             <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/AgencyManagment.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">AgencyManagment.php</span>
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/tagManagment.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">tagManagment.php</span>
              </a>
            </li>
             <li class="nav-item">
              <a class="nav-link text-light" href=" ' . BASE_URL . 'pages/profile/created.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title"> Created managent Penal</span>
              </a>
            </li>
           
            <li class="nav-item">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#ui-basic" aria-expanded="false" aria-controls="ui-basic">
                <i class="menu-icon mdi mdi-floor-plan"></i>
                <span class="menu-title">Banners</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="ui-basic">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"> <a class="nav-link" href="' . BASE_URL . 'pages/profile/home_scree_banner.php">Home Screen Banners</a></li>
                  <li class="nav-item"> <a class="nav-link" href="pages/ui-features/dropdowns.html">Dropdowns</a></li>
                  <li class="nav-item"> <a class="nav-link" href="pages/ui-features/typography.html">Typography</a></li>
                </ul>
              </div>
            </li>
            <li class="nav-item d-none">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#form-elements" aria-expanded="false" aria-controls="form-elements">
                <i class="menu-icon mdi mdi-card-text-outline"></i>
                <span class="menu-title">Form elements</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="form-elements">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"><a class="nav-link text-light" href="pages/forms/basic_elements.html">Basic Elements</a></li>
                </ul>
              </div>
            </li>
            <li class="nav-item d-none">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#charts" aria-expanded="false" aria-controls="charts">
                <i class="menu-icon mdi mdi-chart-line"></i>
                <span class="menu-title">Charts</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="charts">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/charts/chartjs.html">ChartJs</a></li>
                </ul>
              </div>
            </li>
            <li class="nav-item d-none">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#tables" aria-expanded="false" aria-controls="tables">
                <i class="menu-icon mdi mdi-table"></i>
                <span class="menu-title">Tables</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="tables">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/tables/basic-table.html">Basic table</a></li>
                </ul>
              </div>
            </li>
            <li class="nav-item d-none">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#icons" aria-expanded="false" aria-controls="icons">
                <i class="menu-icon mdi mdi-layers-outline"></i>
                <span class="menu-title">Icons</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="icons">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/icons/font-awesome.html">Font Awesome</a></li>
                </ul>
              </div>
            </li>
            <li class="nav-item d-none">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#auth" aria-expanded="false" aria-controls="auth">
                <i class="menu-icon mdi mdi-account-circle-outline"></i>
                <span class="menu-title">User Pages</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="auth">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/samples/blank-page.html"> Blank Page </a></li>
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/samples/error-404.html"> 404 </a></li>
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/samples/error-500.html"> 500 </a></li>
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/samples/login.html"> Login </a></li>
                  <li class="nav-item"> <a class="nav-link text-light" href="pages/samples/register.html"> Register </a></li>
                </ul>
              </div>
            </li>
            <li class="nav-item">
              <a class="nav-link text-light" href="docs/documentation.html">
                <i class="menu-icon mdi mdi-file-document"></i>
                <span class="menu-title">Documentation</span>
              </a>
            </li>
          </ul>
        </nav>
        <!-- partial -->
      <div class="main-panel">
        <div class="content-wrapper">
          <div class="row">
            <div class="col-sm-12">
              <div class="home-tab">';
}


function foot()
{
  echo '  
                
              </div>
            </div>
          </div>
        </div>
        <!-- content-wrapper ends -->
        <!-- partial:partials/_footer.html -->
        <footer class="footer">
          <div class="d-sm-flex justify-content-center justify-content-sm-between">
            <span class="text-muted text-center text-sm-left d-block d-sm-inline-block">Premium <a href="https://www.bootstrapdash.com/" target="_blank">Bootstrap admin template</a> from BootstrapDash.</span>
            <span class="float-none float-sm-end d-block mt-1 mt-sm-0 text-center">Copyright © 2023. All rights reserved.</span>
          </div>
        </footer>
        <!-- partial -->
      </div>
      <!-- main-panel ends -->
    </div>
    <!-- page-body-wrapper ends -->
  </div>
  <!-- container-scroller -->
  <!-- plugins:js -->
  <script src="assets/vendors/js/vendor.bundle.base.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="assets/vendors/bootstrap-datepicker/bootstrap-datepicker.min.js"></script>
  <!-- endinject -->
  <!-- Plugin js for this page -->
  <script src="assets/vendors/chart.js/chart.umd.js"></script>
  <script src="assets/vendors/progressbar.js/progressbar.min.js"></script>
  <!-- End plugin js for this page -->
  <!-- inject:js -->
  <script src="assets/js/off-canvas.js"></script>
  <script src="assets/js/template.js"></script>
  <script src="assets/js/settings.js"></script>
  <script src="assets/js/hoverable-collapse.js"></script>
  <script src="assets/js/todolist.js"></script>
  <!-- endinject -->
  <!-- Custom js for this page-->
  <script src="assets/js/jquery.cookie.js" type="text/javascript"></script>
  <script src="assets/js/dashboard.js"></script>
  <!-- <script src="assets/js/Chart.roundedBarCharts.js"></script> -->
  <!-- End custom js for this page-->
    </body>

    </html>';
}
