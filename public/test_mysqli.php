<?php
// test_mysqli.php
echo "Testing MySQLi extension...\n";

if (extension_loaded('mysqli')) {
    echo "MySQLi extension is loaded!\n";
    
    // Try to connect
    $conn = new mysqli('localhost', 'root', '', 'swanstar_api');
    
    if ($conn->connect_error) {
        echo "Connection failed: " . $conn->connect_error . "\n";
    } else {
        echo "Connection successful!\n";
        $conn->close();
    }
} else {
    echo "MySQLi extension is NOT loaded!\n";
    echo "Available extensions: \n";
    print_r(get_loaded_extensions());
}
?>