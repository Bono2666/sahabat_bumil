import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';
import 'package:http/http.dart' as http;
import '../../main.dart';
import 'package:sahabat_bumil_v2/utils/api.dart';

class Notifications extends StatefulWidget {
  const Notifications({Key? key}) : super(key: key);

  @override
  State<Notifications> createState() => _NotificationsState();
}

class _NotificationsState extends State<Notifications> {
  List? dbNotifications;
  // Midwives (admins) get the forum posts they haven't opened yet instead.
  bool adminMode = false;
  int adminTotal = 0;
  bool markingAll = false;
  late Future futNotifications = loadNotifications();

  Future loadNotifications() async {
    if (prefs.getIsMidwife) {
      final admin = await getAdminNotifications();
      if (admin != null) return admin;
    }
    return getNotifications();
  }

  /// null when the server doesn't accept this account as admin (or no login token).
  Future<List?> getAdminNotifications() async {
    try {
      final response = await http.get(apiUri('adm_notif.php'), headers: authHeaders());
      if (response.statusCode != 200) return null;
      final data = json.decode(response.body);
      adminMode = true;
      adminTotal = data['total'] ?? 0;
      return data['items'] as List;
    } catch (_) {
      return null;
    }
  }

  Future<void> markAdminRead(Map<String, String> fields) async {
    try {
      await http.post(apiUri('adm_notif.php'), headers: authHeaders(), body: fields);
    } catch (_) {}
  }

  Future<void> markAllRead() async {
    setState(() => markingAll = true);
    await markAdminRead({'all': '1'});
    if (!mounted) return;
    setState(() {
      markingAll = false;
      futNotifications = loadNotifications();
    });
  }

  String notificationText(Map item) {
    if (!adminMode) return 'Menanggapi pertanyaan Anda: "${item['title']}"';
    final replies = item['new_replies'] ?? 0;
    if (item['new_question'] == true) {
      return replies > 0
          ? 'Pertanyaan baru dengan $replies tanggapan: "${item['title']}"'
          : 'Pertanyaan baru: "${item['title']}"';
    }
    return '$replies tanggapan baru: "${item['title']}"';
  }

  Future getNotifications() async {
    if (prefs.getPhone.isEmpty) return [];
    var url = apiUri('get_notifications.php', {'phone': prefs.getPhone});
    var response = await http.get(url);
    return json.decode(response.body);
  }

  // The question view's back button opens this page again on top of itself, so a
  // plain pop here went back to the question, which opened this page again, and
  // so on. Go straight back to Home instead.
  void backToHome() {
    if (!Navigator.canPop(context)) {
      Navigator.pushReplacementNamed(context, '/home');
      return;
    }
    Navigator.popUntil(context, (route) => route.settings.name == '/home' || route.isFirst);
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop) backToHome();
      },
      child: Scaffold(
      body: FutureBuilder(
        future: futNotifications,
        builder: (context, snapshot) {
          if (!snapshot.hasData || snapshot.data == null || snapshot.hasError) {
            return Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                SpinKitPulse(
                  color: Theme.of(context).primaryColor,
                ),
              ],
            );
          }
          if (snapshot.connectionState == ConnectionState.done) {
            dbNotifications = snapshot.data as List?;
          }
          return Stack(
            children: [
              SingleChildScrollView(
                physics: const BouncingScrollPhysics(),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding:
                      EdgeInsets.symmetric(horizontal: 6.6.w),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          SizedBox(height: 19.0.h,),
                          Text(
                            'Notifikasi',
                            style: TextStyle(
                              fontSize: 24.0.sp,
                              fontWeight: FontWeight.w700,
                              color: Colors.black,
                            ),
                          ),
                          SizedBox(height: adminMode && dbNotifications!.isNotEmpty ? 1.0.h : 3.1.h,),
                          if (adminMode && dbNotifications!.isNotEmpty)
                            Padding(
                              padding: EdgeInsets.only(bottom: 2.0.h),
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      adminTotal > dbNotifications!.length
                                          ? '${dbNotifications!.length} dari $adminTotal belum dibaca'
                                          : '$adminTotal belum dibaca',
                                      style: TextStyle(
                                        color: Theme.of(context).unselectedWidgetColor,
                                        fontSize: 10.0.sp,
                                      ),
                                    ),
                                  ),
                                  InkWell(
                                    onTap: markingAll ? null : markAllRead,
                                    child: Padding(
                                      padding: EdgeInsets.symmetric(vertical: 1.0.h),
                                      child: Text(
                                        markingAll ? 'Menandai...' : 'Tandai semua dibaca',
                                        style: TextStyle(
                                          color: Theme.of(context).primaryColor,
                                          fontSize: 11.0.sp,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                        ],
                      ),
                    ),
                    dbNotifications!.isNotEmpty ? SizedBox(
                      child: ListView.builder(
                        shrinkWrap: true,
                        itemCount: dbNotifications!.length,
                        physics: const NeverScrollableScrollPhysics(),
                        padding: EdgeInsets.only(top: 0, left: 6.6.w, right: 6.6.w),
                        itemBuilder: (context, index) {
                          return Padding(
                            padding: EdgeInsets.symmetric(vertical: 1.0.w),
                            child: Column(
                              children: [
                                InkWell(
                                  onTap: () async {
                                    // Admins: opening a post marks it (and its replies) read.
                                    if (adminMode) await markAdminRead({'question': '${dbNotifications![index]['question']}'});
                                    if (!context.mounted) return;
                                    prefs.setQuestionId(dbNotifications![index]['question']);
                                    prefs.setBackRoute('/notifications');
                                    Navigator.pushReplacementNamed(context, '/questionView');
                                  },
                                  child: Container(
                                    width: 86.6.w,
                                    decoration: BoxDecoration(
                                        color: Colors.white,
                                        borderRadius:
                                        const BorderRadius.all(
                                          Radius.circular(12),
                                        ),
                                        boxShadow: [
                                          BoxShadow(
                                            color: Theme.of(context)
                                                .shadowColor,
                                            blurRadius: 6.0,
                                            offset: const Offset(0, 3),
                                          ),
                                        ]),
                                    child: Column(
                                      crossAxisAlignment:
                                      CrossAxisAlignment.start,
                                      children: [
                                        Padding(
                                          padding: EdgeInsets.fromLTRB(4.4.w, 5.6.w, 4.4.w, 5.6.w),
                                          child: Column(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              Row(
                                                crossAxisAlignment: CrossAxisAlignment.center,
                                                children: [
                                                  Stack(
                                                    alignment: AlignmentDirectional.center,
                                                    children: [
                                                      Container(
                                                        width: 6.7.w,
                                                        height: 6.7.w,
                                                        decoration: BoxDecoration(
                                                          borderRadius: const BorderRadius.all(Radius.circular(30)),
                                                          color: Theme.of(context).primaryColor,
                                                        ),
                                                      ),
                                                      SizedBox(
                                                        width: 3.1.w,
                                                        height: 3.1.w,
                                                        child: FittedBox(
                                                          child: Image.asset(
                                                            'images/ic_profil.png',
                                                          ),
                                                        ),
                                                      )
                                                    ],
                                                  ),
                                                  SizedBox(width: 1.4.w,),
                                                  Column(
                                                    children: [
                                                      SizedBox(height: 0.8.w,),
                                                      Text(
                                                        dbNotifications![index]['name'] == '' ? 'Anonymous' : dbNotifications![index]['name'],
                                                        style: TextStyle(
                                                          color: Colors.black,
                                                          fontSize: 10.0.sp,
                                                          fontWeight: FontWeight.w700,
                                                        ),
                                                      ),
                                                    ],
                                                  ),
                                                  const Expanded(child: SizedBox()),
                                                  Text(
                                                    dbNotifications![index]['date'],
                                                    style: TextStyle(
                                                      color: Theme.of(context).unselectedWidgetColor,
                                                      fontSize: 7.0.sp,
                                                    ),
                                                  ),
                                                ],
                                              ),
                                              SizedBox(height: 3.3.w,),
                                              Text(
                                                notificationText(dbNotifications![index]),
                                                style: TextStyle(
                                                  color: Colors.black,
                                                  fontSize: 13.0.sp,
                                                ),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                                SizedBox(height: 3.3.w,),
                              ],
                            ),
                          );
                        },
                      ),
                    ) : Column(
                      crossAxisAlignment: CrossAxisAlignment.center,
                      children: [
                        SizedBox(height: 2.5.h,),
                        Image.asset(
                          'images/no_notification.png',
                          height: 52.0.w,
                        ),
                        SizedBox(height: 3.4.h,),
                        Text(
                          "Tidak ada notifikasi saat ini",
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.background,
                            fontWeight: FontWeight.w700,
                            fontSize: 12.0.sp,
                          ),
                          textAlign: TextAlign.center,
                        ),
                        SizedBox(height: 1.3.h,),
                        Padding(
                          padding: EdgeInsets.symmetric(horizontal: 6.7.w),
                          child: Text(
                            'Notifikasi Anda akan muncul ditandai dengan tanda merah '
                                "pada ikon pesan di bagian atas layar",
                            style: TextStyle(
                              color: Colors.black,
                              fontSize: 10.0.sp,
                              height: 1.2,
                            ),
                            textAlign: TextAlign.center,
                          ),
                        ),
                      ],
                    ),
                    SizedBox(height: 11.3.h,),
                  ],
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Stack(
                    children: [
                      Column(
                        children: [
                          Container(
                            height: 4.0.h,
                            color: Colors.white,
                          ),
                          Container(
                            height: 11.0.h,
                            decoration: BoxDecoration(
                                gradient: LinearGradient(
                                  begin: Alignment.topCenter,
                                  end: Alignment.bottomCenter,
                                  colors: [
                                    Colors.white, Colors.white.withValues(alpha: 0.0),
                                  ],
                                )
                            ),
                          ),
                        ],
                      ),
                      InkWell(
                        onTap: () {
                          backToHome();
                        },
                        child: Container(
                          width: 19.0.w,
                          height: 15.0.h,
                          decoration: BoxDecoration(
                            color: Theme.of(context).primaryColor,
                            borderRadius: const BorderRadius.only(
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
                                  color: Colors.white,
                                  size: 5.2.w,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ],
          );
        },
      ),
    ),
    );
  }
}
