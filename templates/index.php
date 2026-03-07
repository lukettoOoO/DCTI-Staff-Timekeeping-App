<!DOCTYPE html>
<html>

<head>
    <title>Hello World Page</title>
    <style>
        /* Necessary style definitions for the page */
        /* Center the content vertically and horizontally */
        myPageContent {
            width: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            height: 100%;
        }

        /* Style the header with a background color */
        /* and some padding */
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
        $getParameter = $_['myMessage'];

        if (isset($getParameter) && $getParameter !== '') {
            if($getParameter === 'write_success') {
                echo '<myHeader>File created successfully!</myHeader>';
                // Display a back button
                $submitGetParameter = '';
                $buttonText = 'Back';
            }
            if($getParameter === 'error') {
                echo '<myHeader style="background-color: red;">Error writing to file!</myHeader>';
                echo '<p style="color: white; background: #333; padding: 10px; border-radius: 5px;">Detalii: ' . ($_['techError'] ?? 'Eroare necunoscută') . '</p>';

                $submitGetParameter = '';
                $buttonText = 'Retry';
            }
        } else {
            // If no get parameters were specified
            // Display a "Click to write file" button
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