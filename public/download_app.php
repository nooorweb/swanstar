<?php
$apkFile = "apk/swanstar.apk";

if (!file_exists($apkFile)) {
    die("APK file not found");
}
?>



<!DOCTYPE html>
<html>
<head>
    <title>Download Swan Star App</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            font-family: Arial;
            background: #f5f5f5;
            text-align: center;
            padding: 40px;
        }
        .card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            max-width: 400px;
            margin: auto;
            box-shadow: 0 0 10px rgba(0,0,0,.1);
        }
        .btn {
            display: inline-block;
            padding: 15px 25px;
            background: #28a745;
            color: #fff;
            text-decoration: none;
            border-radius: 5px;
            font-size: 18px;
        }
    </style>
</head>
<body>

<div class="card">
    <h2>Swan Star Android App</h2>
    <p>Latest Version Available</p>

    <a class="btn" href="<?php echo $apkFile; ?>" download>
        ⬇ Download APK
    </a>

    <p style="margin-top:15px;font-size:12px;color:#666;">
        Allow "Install from unknown sources" if asked.
    </p>
</div>

</body>
</html>










