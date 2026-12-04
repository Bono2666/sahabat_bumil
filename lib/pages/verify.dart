import 'package:flutter/material.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';
import 'package:intl/intl.dart';
import 'package:sahabat_bumil_v2/main.dart';
import 'package:sahabat_bumil_v2/services/auth_api.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';
import 'package:http/http.dart' as http;
import 'package:sahabat_bumil_v2/pages/aqiqah/checkout.dart';
import 'package:url_launcher/url_launcher.dart';

class Verify extends StatefulWidget {
  const Verify({Key? key}) : super(key: key);

  @override
  State<Verify> createState() => _VerifyState();
}

class _VerifyState extends State<Verify> {
  var code = TextEditingController();
  bool isSending = false, isVerifying = false;
  String errorMsg = '';

  Future addUser() async {
    var url = 'https://sahabataqiqah.co.id/sahabat_bumil/api/add_user.php';
    await http.post(Uri.parse(url), body: {
      'phone': prefs.getPhone,
      'isoCode': prefs.getIsoCode,
      'dialCode': prefs.getDialCode,
    });
  }

  @override
  void initState() {
    super.initState();
    sendCode();
  }

  // Requests a WhatsApp OTP for the number entered on the previous screen.
  Future<void> sendCode() async {
    if (isSending) return;
    setState(() {
      isSending = true;
      errorMsg = '';
    });
    final result = await AuthApi.sendOtp(prefs.getPhone);
    if (!mounted) return;
    setState(() {
      isSending = false;
      if (!result.success) errorMsg = result.message ?? 'Kode gagal dikirim.';
    });
  }

  Future<void> verifyCode() async {
    if (isVerifying) return;
    if (code.text.length != 6) {
      setState(() => errorMsg = 'Kode OTP tidak valid');
      return;
    }
    setState(() {
      isVerifying = true;
      errorMsg = '';
    });
    final result = await AuthApi.verifyOtp(prefs.getPhone, code.text);
    if (!mounted) return;
    if (!result.success || result.token == null) {
      setState(() {
        isVerifying = false;
        errorMsg = result.message ?? 'Kode OTP tidak valid';
      });
      return;
    }
    prefs.setAuthToken(result.token!);
    onSignedIn();
  }

  void onSignedIn() {
    prefs.setIsSignIn(true);
    addUser();
    if (prefs.getGoRoute == '/monitoring') {
      if (prefs.getBasecount == '') {
        Navigator.pushNamedAndRemoveUntil(context, '/updpregnancy', (route) => true);
      } else {
        Navigator.pushNamedAndRemoveUntil(context, '/monitoring', (route) => true);
      }
    } else if (prefs.getGoRoute == '/checkout') {
      // Simpan ke History
      Checkout().addOrder(DateFormat('yyyy-MM-dd', 'id_ID').format(DateTime.now()), prefs.getIdProduct, prefs.getQty.toString(), prefs.getPhone);

      // Pesan Sekarang via WA
      // ignore: deprecated_member_use
      launch(prefs.getMsg);
      Checkout().updTotalOrder(prefs.getTotOrder);

      Navigator.pushNamedAndRemoveUntil(context, '/aqiqah', (route) => true);
    } else {
      Navigator.pushNamedAndRemoveUntil(context, prefs.getGoRoute, (route) => true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Stack(
        children: [
          SingleChildScrollView(
            physics: BouncingScrollPhysics(),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: 7.0.w,),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(height: 19.0.h,),
                  Text(
                    'Masukkan Kode',
                    style: TextStyle(
                      fontSize: 24.0.sp,
                      color: Theme.of(context).colorScheme.background,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  SizedBox(height: 1.9.h,),
                  Text(
                    'Masukkan Kode yang dikirim melalui WhatsApp.',
                    style: TextStyle(
                      fontSize: 15.0.sp,
                      color: Theme.of(context).colorScheme.background,
                      height: 1.2,
                    ),
                  ),
                  SizedBox(width: 1.6.h,),
                  TextField(
                    controller: code,
                    onChanged: (str) {
                      if (errorMsg != '') {
                        setState(() {
                          errorMsg = '';
                        });
                      }
                    },
                    style: TextStyle(
                      fontSize: 20.0.sp,
                    ),
                    maxLength: 6,
                    keyboardType: TextInputType.number,
                  ),
                  errorMsg != ''
                      ? Row(
                    children: [
                      SizedBox(
                        width: 4.0.w,
                        height: 4.0.w,
                        child: Image.asset(
                          'images/ic_error.png',
                          fit: BoxFit.cover,
                        ),
                      ),
                      SizedBox(width: 1.0.w,),
                      Expanded(
                        child: Text(
                          errorMsg,
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.error,
                            fontSize: 10.0.sp,
                          ),
                        ),
                      ),
                    ],
                  )
                      : Container(),
                  SizedBox(height: 5.0.h,),
                  InkWell(
                    onTap: sendCode,
                    child: Text(
                      'Kirim Ulang Kode',
                      style: TextStyle(
                        fontSize: 15.0.sp,
                        color: Theme.of(context).primaryColor,
                      ),
                    ),
                  ),
                  SizedBox(height: 2.2.h,),
                  InkWell(
                    onTap: () => Navigator.pop(context),
                    child: Text(
                      'Ganti Nomor',
                      style: TextStyle(
                        fontSize: 15.0.sp,
                        color: Theme.of(context).primaryColor,
                      ),
                    ),
                  ),
                  Padding(
                    padding: EdgeInsets.only(top: 5.0.h),
                    child: Visibility(
                      visible: isSending || isVerifying,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.center,
                        children: [
                          SpinKitThreeBounce(
                            color: Theme.of(context).primaryColor,
                            size: 32,
                          ),
                        ],
                      ),
                    ),
                  ),
                  SizedBox(height: 11.3.h,),
                ],
              ),
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              InkWell(
                onTap: () => Navigator.pop(context),
                child: Container(
                  width: 19.0.w,
                  height: 15.0.h,
                  decoration: BoxDecoration(
                    color: Theme.of(context).primaryColor,
                    borderRadius: BorderRadius.only(
                      bottomRight: Radius.circular(40),
                    ),
                  ),
                  child: Stack(
                    alignment: AlignmentDirectional.bottomCenter,
                    children: [
                      SizedBox(
                        width: 19.0.w,
                        height: 19.0.w,
                        child: Icon(
                          Icons.arrow_back_ios_new_rounded,
                          size: 5.2.w,
                          color: Colors.white,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              Expanded(child: SizedBox()),
              Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  InkWell(
                    onTap: verifyCode,
                    child: Container(
                      width: 74.0.w,
                      height: 12.0.h,
                      decoration: BoxDecoration(
                        color: Theme.of(context).primaryColor,
                        borderRadius: BorderRadius.only(
                          topLeft: Radius.circular(40),
                        ),
                      ),
                      child: Center(
                        child: Text(
                          'Verifikasi',
                          style: TextStyle(
                            color: Colors.white,
                            fontWeight: FontWeight.w500,
                            fontSize: 13.0.sp,
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }
}
