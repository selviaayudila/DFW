<?php
require 'config.php';

if (!$conn) {
    die("Koneksi ke database gagal: " . mysqli_connect_error());
}

$data = $conn->query("SELECT * FROM workflow_steps");
$dataList = $conn->query("SELECT * FROM data_list");

$columns = [];
$firstRow = null;
if ($data && $data->num_rows > 0) {
    $firstRow = $data->fetch_assoc();
    $columns = array_keys($firstRow);
    $data->data_seek(0);
}

$dataListColumns = [];
if ($dataList && $dataList->num_rows > 0) {
    $firstDataList = $dataList->fetch_assoc();
    $dataListColumns = array_keys($firstDataList);
    $dataList->data_seek(0);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="dist/img/logo.png" type="image/png">
    <title>Workflow Upload - Digital Form Workflow</title>

    <!-- Stylesheets -->
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
    <link rel="stylesheet" href="plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">
    <link rel="stylesheet" href="plugins/datatables-buttons/css/buttons.bootstrap4.min.css">
    <link rel="stylesheet" href="dist/css/adminlte.min.css">
    <link rel="stylesheet" href="dist/css/sweetalert2.min.css">

    <style>
        body {
            padding-top: 0 !important;
        }
        
        .main-header {
            position: relative;
            z-index: 1030;
        }
        
        .content-wrapper {
            margin-left: 250px;
            margin-top: 0 !important;
            min-height: calc(100vh - 56px);
        }
        
        body.sidebar-collapse .content-wrapper {
            margin-left: 0;
        }
        
        @media (max-width: 767px) {
            .content-wrapper {
                margin-left: 0 !important;
            }
            
            .main-sidebar {
                position: fixed !important;
                z-index: 1040;
            }
        }
        
        .content-wrapper {
            transition: margin-left 0.3s ease;
        }
        
        @media (max-width: 576px) {
            .upload-form .row {
                margin: 0;
            }
            .upload-form .col-md-8,
            .upload-form .col-md-4 {
                padding: 0 15px;
            }
            .upload-form .form-group {
                margin-bottom: 15px;
            }
        }
        
        .card {
            margin-bottom: 20px;
            box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 3px rgba(0,0,0,.2);
        }
        
        .table-responsive {
            border: none;
        }
        
        .content-header {
            padding: 15px 15px 0;
        }
        
        .content {
            padding: 15px;
        }

        .custom-file-label::after {
            content: "Browse";
        }
        
        .custom-file-input:focus ~ .custom-file-label {
            border-color: #80bdff;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }

        .card-primary:not(.card-outline) > .card-header {
            background-color: #007bff;
        }

        .card-success:not(.card-outline) > .card-header {
            background-color: #28a745;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">

    <?php include 'nav.php'; ?>
    <?php include 'sidebar.php'; ?>

    <!-- Content Wrapper -->
    <div class="content-wrapper">
        <!-- Content Header -->
        <section class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1>Workflow Management</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="#">Workflow</a></li>
                            <li class="breadcrumb-item active">View</li>
                        </ol>
                    </div>
                </div>
            </div>
        </section>

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                
                <!-- Upload Section for Workflow Steps -->
                <div class="row">
                    <div class="col-12">
                        <div class="card card-navy">
                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="fas fa-sitemap mr-2"></i>
                                    Upload Workflow Steps
                                </h3>
                            </div>
                            <div class="card-body">
                                <p class="text-muted mb-3">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Upload an Excel file to add workflow steps data to the database
                                </p>
                                
                                <form action="workflow.php" method="post" enctype="multipart/form-data" class="upload-form">
                                    <div class="row">
                                        <div class="col-md-8 col-12">
                                            <div class="form-group">
                                                <label for="excelFile">
                                                    <i class="fas fa-file-excel mr-1"></i>
                                                    Select Excel File:
                                                </label>
                                                <div class="input-group">
                                                    <div class="custom-file">
                                                        <input type="file" class="custom-file-input" name="excelFile" id="excelFile" accept=".xlsx,.xls" required>
                                                        <label class="custom-file-label" for="excelFile">Choose file...</label>
                                                    </div>
                                                </div>
                                                <small class="form-text text-muted">
                                                    <i class="fas fa-file-excel mr-1"></i>
                                                    Accepted formats: .xlsx, .xls
                                                </small>
                                            </div>
                                        </div>
                                        <div class="col-md-4 col-12">
                                            <div class="form-group">
                                                <label>&nbsp;</label>
                                                <button type="submit" class="btn btn-dark btn-block">
                                                    <i class="fas fa-upload mr-1"></i> Upload Workflow Steps
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Upload Section for Data List -->
                <div class="row">
                    <div class="col-12">
                        <div class="card card-navy">
                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="fas fa-database mr-2"></i>
                                    Upload Data List
                                </h3>
                            </div>
                            <div class="card-body">
                                <p class="text-muted mb-3">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    Upload an Excel file to add data to the list used by the INPUT_DROPBOX component
                                </p>
                                
                                <form action="datalist_upload.php" method="post" enctype="multipart/form-data" class="upload-form">
                                    <div class="row">
                                        <div class="col-md-8 col-12">
                                            <div class="form-group">
                                                <label for="dataListFile">
                                                    <i class="fas fa-file-excel mr-1"></i>
                                                    Select Excel File:
                                                </label>
                                                <div class="input-group">
                                                    <div class="custom-file">
                                                        <input type="file" class="custom-file-input" name="dataListFile" id="dataListFile" accept=".xlsx,.xls" required>
                                                        <label class="custom-file-label" for="dataListFile">Choose file...</label>
                                                    </div>
                                                </div>
                                                <small class="form-text text-muted">
                                                    <i class="fas fa-file-excel mr-1"></i>
                                                    Format: WorkFlowName, CompName, CompValue, RefValue
                                                </small>
                                            </div>
                                        </div>
                                        <div class="col-md-4 col-12">
                                            <div class="form-group">
                                                <label>&nbsp;</label>
                                                <button type="submit" class="btn btn-dark btn-block">
                                                    <i class="fas fa-upload mr-1"></i> Upload Data List
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Data Table Section - Workflow Steps -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">
                                    Workflow Steps Data
                                </h3>
                                <div class="card-tools">
                                    <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="workflowTable" class="table table-bordered table-striped table-hover">
                                        <thead class="thead-default">
                                            <tr>
                                                <th style="width: 50px;">No</th>
                                                <?php foreach ($columns as $col): ?>
                                                    <?php if ($col !== 'id'): ?>
                                                        <th><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$col))) ?></th>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            if ($data && $data->num_rows > 0) {
                                                $no = 1;
                                                while ($row = $data->fetch_assoc()):
                                            ?>
                                                <tr>
                                                    <td class="text-center"><?= $no++ ?></td>
                                                    <?php foreach ($columns as $col): ?>
                                                        <?php if ($col !== 'id'): ?>
                                                            <td><?= htmlspecialchars((string)($row[$col] ?? '')) ?></td>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </tr>
                                            <?php
                                                endwhile;
                                            } else {
                                                $colCount = count($columns);
                                                echo '<tr><td colspan="' . $colCount . '" class="text-center text-muted">';
                                                echo '<i class="fas fa-database mr-2"></i>No records found';
                                                echo '</td></tr>';
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Data Table Section - Data List -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">
                                    Data List
                                </h3>
                                <div class="card-tools">
                                    <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="dataListTable" class="table table-bordered table-striped table-hover">
                                        <thead class="thead-default">
                                            <tr>
                                                <th style="width: 50px;">No</th>
                                                <?php foreach ($dataListColumns as $col): ?>
                                                    <?php if ($col !== 'id'): ?>
                                                        <th><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$col))) ?></th>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            if ($dataList && $dataList->num_rows > 0) {
                                                $no = 1;
                                                while ($row = $dataList->fetch_assoc()):
                                            ?>
                                                <tr>
                                                    <td class="text-center"><?= $no++ ?></td>
                                                    <?php foreach ($dataListColumns as $col): ?>
                                                        <?php if ($col !== 'id'): ?>
                                                            <td><?= htmlspecialchars((string)($row[$col] ?? '')) ?></td>
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </tr>
                                            <?php
                                                endwhile;
                                            } else {
                                                $colCount = count($dataListColumns);
                                                echo '<tr><td colspan="' . ($colCount > 0 ? $colCount : 1) . '" class="text-center text-muted">';
                                                echo '<i class="fas fa-database mr-2"></i>No records found';
                                                echo '</td></tr>';
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
            </div>
        </section>
    </div>

    <?php include 'footer.php'; ?>
</div>

<!-- Scripts -->
<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/datatables/jquery.dataTables.min.js"></script>
<script src="plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
<script src="plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
<script src="plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.bootstrap4.min.js"></script>
<script src="plugins/jszip/jszip.min.js"></script>
<script src="plugins/pdfmake/pdfmake.min.js"></script>
<script src="plugins/pdfmake/vfs_fonts.js"></script>
<script src="plugins/datatables-buttons/js/buttons.html5.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.print.min.js"></script>
<script src="plugins/datatables-buttons/js/buttons.colVis.min.js"></script>
<script src="dist/js/adminlte.min.js"></script>
<script src="dist/js/sweetalert2.min.js"></script>

<script>
$(document).ready(function () {
    // Initialize DataTables
    var workflowTable = $("#workflowTable").DataTable({
        "scrollX": true,
        "autoWidth": false,
        "paging": true,
        "lengthChange": true,
        "searching": true,
        "ordering": true,
        "info": true
    });

    var dataListTable = $("#dataListTable").DataTable({
        "scrollX": true,
        "autoWidth": false,
        "paging": true,
        "lengthChange": true,
        "searching": true,
        "ordering": true,
        "info": true
    });

    // Handle custom file input - Show selected filename
    $('.custom-file-input').on('change', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).siblings('.custom-file-label').html(fileName);
    });

    // Handle sidebar toggle
    $('[data-widget="pushmenu"]').on('click', function() {
        setTimeout(function() {
            workflowTable.columns.adjust().responsive.recalc();
            dataListTable.columns.adjust().responsive.recalc();
        }, 350);
    });

    // Adjust table on window resize
    $(window).on('resize', function() {
        workflowTable.columns.adjust().responsive.recalc();
        dataListTable.columns.adjust().responsive.recalc();
    });

    // Card collapse functionality
    $('[data-card-widget="collapse"]').on('click', function() {
        setTimeout(function() {
            workflowTable.columns.adjust();
            dataListTable.columns.adjust();
        }, 350);
    });
});
</script>

</body>
</html>