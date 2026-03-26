<!DOCTYPE html>
<html>

<head>
    <title>DCTI Staff Timekeeping</title>
    <style>

        myPageContent {
            width: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            height: 100%;
        }

        myHeader {
            background-color: #4CAFF0;
            color: #ffffff;
            border-radius: 10px;
            padding: 10px;
            font-size: 36px;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>
    <myPageContent>
        <?php
        $getParameter = $_['myMessage']; // accessing variables passed from the controller using the global $_ array (this is specific the the Nextcloud API)
        
        ?>
    </myPageContent>
</body>

</html>