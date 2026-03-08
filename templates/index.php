<!DOCTYPE html>
<html>

<head>
    <title>Hello World Page</title>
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

        if (isset($getParameter) && $getParameter !== '') {
            if($getParameter === 'write_success') {
                echo '<myHeader>File created successfully!</myHeader>';
                // display a back button
                $submitGetParameter = ''; // if back button is pressed, return to default state
                $buttonText = 'Back';
            }
            if($getParameter === 'error') {
                echo '<myHeader style="background-color: red;">Error writing to file!</myHeader>';
                echo '<p style="color: white; background: #333;>Details: ' . ($_['techError'] ?? 'Unknown error!') . '</p>';
                // display a retry button
                $submitGetParameter = '';
                $buttonText = 'Retry';
            }
        } else {
            // if no get parameters were specified (default state)
            // display a "Click to write file" button
            $submitGetParameter = 'write';
            $buttonText = 'Click to write file';
        }
        ?>
        <!-- Display the button -->
        <form method="GET" action="">
            <button type="submit" name="getParameter" value="<?php echo $submitGetParameter; ?>">
                <?php echo $buttonText; ?>
            </button>
        </form>
    </myPageContent>
</body>

</html>