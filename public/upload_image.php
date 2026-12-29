<?php
$targetDir = "assets/";

if (!is_dir($targetDir)) {
    mkdir($targetDir, 0755, true);
}

if (!empty($_FILES["image"]["name"])) {
    $fileName = time() . "_" . basename($_FILES["image"]["name"]);
    $targetFilePath = $targetDir . $fileName;

    if (move_uploaded_file($_FILES["image"]["tmp_name"], $targetFilePath)) {
        $imageURL = "https://swanstarvoice.online/" . $targetFilePath;
        echo json_encode(["status" => "success", "image_path" => $imageURL]);
    } else {
        echo json_encode(["status" => "error", "message" => "Image upload failed"]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "No image provided"]);
}
?>
