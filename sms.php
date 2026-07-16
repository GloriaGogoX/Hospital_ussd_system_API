<?php

function sendSMS($phone, $message)
{
    $username = "sandbox";
    $apiKey   = "atsk_b73682d59be324274d4fc82211fecb6d471c4760cb3213052de78c477b5ad1694e7dad54";

    $url = "https://api.sandbox.africastalking.com/version1/messaging";

    $data = [
        "username" => $username,
        "to"       => $phone,
        "message"  => $message
    ];

    $headers = [
        "Accept: application/json",
        "Content-Type: application/x-www-form-urlencoded",
        "apiKey: $apiKey"
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $response = curl_exec($ch);
    curl_close($ch);

    return $response; 
}