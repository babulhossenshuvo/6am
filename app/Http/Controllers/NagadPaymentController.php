<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use App\Traits\Processor;
use App\Models\PaymentRequest;

class NagadPaymentController extends Controller
{
    use Processor;

    private $config_values;
    private $base_url;
    private $merchant_id;
    private $merchant_number;
    private $public_key;
    private $private_key;
    private PaymentRequest $payment;
    private $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $config = $this->payment_config('nagad', 'payment_config');
        if (!is_null($config) && $config->mode == 'live') {
            $this->config_values = json_decode($config->live_values);
            $this->base_url = 'https://api.mynagad.com/api/dfs';
        } elseif (!is_null($config) && $config->mode == 'test') {
            $this->config_values = json_decode($config->test_values);
            $this->base_url = 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs';
        }

        if ($config) {
            $this->merchant_id = $this->config_values->merchant_id;
            $this->merchant_number = $this->config_values->merchant_number;
            $this->public_key = $this->config_values->public_key;
            $this->private_key = $this->config_values->private_key;
        }

        $this->payment = $payment;
        $this->user = $user;
    }

    private function encryptData($data)
    {
        $publicKey = "-----BEGIN PUBLIC KEY-----\n" . $this->public_key . "\n-----END PUBLIC KEY-----";
        openssl_public_encrypt($data, $encrypted, $publicKey);
        return base64_encode($encrypted);
    }

    private function signData($data)
    {
        $privateKey = "-----BEGIN PRIVATE KEY-----\n" . $this->private_key . "\n-----END PRIVATE KEY-----";
        openssl_sign($data, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    private function generateRandomString($length = 40)
    {
        return substr(str_shuffle(str_repeat($x = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($length / strlen($x)))), 1, $length);
    }

    public function make_payment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_id' => 'required|uuid'
        ]);

        if ($validator->fails()) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_400, null, $this->error_processor($validator)), 400);
        }

        $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        if (!isset($data)) {
            return response()->json($this->response_formatter(GATEWAYS_DEFAULT_204), 200);
        }

        $orderId = 'ORD' . time() . rand(1000, 9999);
        $amount = (string) round($data->payment_amount, 2);
        $datetime = date('YmdHis');

        // Initialize payment
        $sensitiveData = [
            'merchantId' => $this->merchant_id,
            'datetime' => $datetime,
            'orderId' => $orderId,
            'challenge' => $this->generateRandomString()
        ];

        $postData = [
            'accountNumber' => $this->merchant_number,
            'dateTime' => $datetime,
            'sensitiveData' => $this->encryptData(json_encode($sensitiveData)),
            'signature' => $this->signData(json_encode($sensitiveData))
        ];

        $url = $this->base_url . '/remote-payment-gateway-1.0/api/dfs/check-out/initialize/' . $this->merchant_id . '/' . $orderId;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-KM-Api-Version: v-0.2.0',
            'X-KM-IP-V4: ' . request()->ip(),
            'X-KM-Client-Type: PC_WEB'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);

        if (isset($result['sensitiveData']) && isset($result['signature'])) {
            // Complete payment
            $callbackUrl = route('nagad.callback', ['payment_id' => $request['payment_id']]);

            $sensitiveDataComplete = [
                'merchantId' => $this->merchant_id,
                'orderId' => $orderId,
                'currencyCode' => '050',
                'amount' => $amount,
                'challenge' => $result['challenge']
            ];

            $postDataComplete = [
                'sensitiveData' => $this->encryptData(json_encode($sensitiveDataComplete)),
                'signature' => $this->signData(json_encode($sensitiveDataComplete)),
                'merchantCallbackURL' => $callbackUrl
            ];

            $urlComplete = $this->base_url . '/remote-payment-gateway-1.0/api/dfs/check-out/complete/' . $result['paymentReferenceId'];

            $chComplete = curl_init($urlComplete);
            curl_setopt($chComplete, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'X-KM-Api-Version: v-0.2.0',
                'X-KM-IP-V4: ' . request()->ip(),
                'X-KM-Client-Type: PC_WEB'
            ]);
            curl_setopt($chComplete, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($chComplete, CURLOPT_POST, true);
            curl_setopt($chComplete, CURLOPT_POSTFIELDS, json_encode($postDataComplete));
            curl_setopt($chComplete, CURLOPT_FOLLOWLOCATION, 1);
            curl_setopt($chComplete, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

            $responseComplete = curl_exec($chComplete);
            curl_close($chComplete);

            $resultComplete = json_decode($responseComplete, true);

            if (isset($resultComplete['callBackUrl'])) {
                // Store order ID in session for callback
                session(['nagad_order_id_' . $request['payment_id'] => $orderId]);
                return redirect()->away($resultComplete['callBackUrl']);
            }
        }

        return redirect()->route('payment-fail');
    }

    public function callback(Request $request)
    {
        $paymentRefId = $request->input('payment_ref_id');
        $orderId = session('nagad_order_id_' . $request['payment_id']);

        if (!$orderId) {
            return redirect()->route('payment-fail');
        }

        // Verify payment
        $url = $this->base_url . '/remote-payment-gateway-1.0/api/dfs/verify/payment/' . $paymentRefId;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-KM-Api-Version: v-0.2.0',
            'X-KM-IP-V4: ' . request()->ip(),
            'X-KM-Client-Type: PC_WEB'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'GET');
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);

        if (isset($result['status']) && $result['status'] == 'Success') {
            $this->payment::where(['id' => $request['payment_id']])->update([
                'payment_method' => 'nagad',
                'is_paid' => 1,
                'transaction_id' => $result['issuerPaymentRefNo'] ?? $paymentRefId,
            ]);

            $data = $this->payment::where(['id' => $request['payment_id']])->first();

            if (isset($data) && function_exists($data->success_hook)) {
                call_user_func($data->success_hook, $data);
            }

            // Clear session
            session()->forget('nagad_order_id_' . $request['payment_id']);

            return $this->payment_response($data, 'success');
        }

        $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();
        if (isset($payment_data) && function_exists($payment_data->failure_hook)) {
            call_user_func($payment_data->failure_hook, $payment_data);
        }

        return $this->payment_response($payment_data, 'fail');
    }
}
