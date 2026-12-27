import 'dart:convert';
import 'package:cloud_firestore/cloud_firestore.dart';
import 'package:flutter/material.dart';
import 'package:percent_indicator/percent_indicator.dart';
import 'package:sahabat_bumil_v2/db/checklist_db.dart';
import 'package:sahabat_bumil_v2/main.dart';
import 'package:sahabat_bumil_v2/model/checklist_model.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';
import 'package:smooth_page_indicator/smooth_page_indicator.dart';
import 'package:dotted_line/dotted_line.dart';
import 'package:flutter_html/flutter_html.dart';
import 'package:shimmer/shimmer.dart';
import 'package:http/http.dart' as http;
import 'package:intl/intl.dart';
import 'package:sahabat_bumil_v2/utils/api.dart';
import 'package:sahabat_bumil_v2/utils/articles.dart';

class Monitoring extends StatefulWidget {
  @override
  _MonitoringState createState() => _MonitoringState();
}

class _MonitoringState extends State<Monitoring> {
  int currentPage = 0, totalDays = 0;
  String imageUrl = '', imgChecklist = '';
  PageController? pageController;
  List<QueryDocumentSnapshot>? document, checkListData;
  List<Article>? listArticle;
  List? dbProfile;
  var db = ChecklistDb();
  // Loaded once per visit, all at the same time, not again on every rebuild
  // (each week swipe used to fetch the timeline, articles and profile again).
  late final Future futTimeline = FirebaseFirestore.instance.collection('timeline').get();
  late final Future futArticle = ArticleRepo.all();
  late final Future futUser = getUser();
  late final Future<QuerySnapshot<Map<String, dynamic>>> checklistFuture = loadChecklist();

  /// Fetches the checklist from Firestore and stores any items missing locally
  /// before the list is shown, so the week's items are there on first read.
  Future<QuerySnapshot<Map<String, dynamic>>> loadChecklist() async {
    final snap = await FirebaseFirestore.instance.collection('checklist').get();
    await db.insertMissing([
      for (final doc in snap.docs)
        Checklist(
          clId: doc.id,
          clWeek: doc.get('week'),
          clTitle: doc.get('title'),
          clImage: doc.get('image'),
          clChecked: 0,
        ),
    ]);
    return snap;
  }
  bool firstBuild = true;
  // Real days since HPHT, before clamping to the timeline (currentPage is clamped).
  int daysSinceHpht = 0;
  DateTime? hplDate;

  /// Pregnancies rarely go past 42 weeks, so 14+ days after HPL (or an HPHT
  /// that is still in the future) means the profile is probably out of date.
  bool get needsProfileUpdate => daysSinceHpht < 0 || daysSinceHpht > totalDays + 14;

  /// Day used for "days to / past HPL": the real day while the timeline sits at
  /// the edge it was clamped to, otherwise the day being viewed.
  int get hplDay {
    final lastDay = (document?.length ?? 1) - 1;
    if (daysSinceHpht > lastDay && currentPage == lastDay) return daysSinceHpht;
    if (daysSinceHpht < 0 && currentPage == 0) return daysSinceHpht;
    return currentPage;
  }

  Future getUser() async {
    var url = apiUri('get_user.php', {'phone': prefs.getPhone});
    var response = await http.get(url);
    return json.decode(response.body);
  }

  void openProfileUpdate() {
    // After saving, the pregnancy profile page returns to prefs.getGoRoute.
    prefs.setRoute('/monitoring');
    prefs.setGoRoute('/monitoring');
    Navigator.pushReplacementNamed(context, '/updpregnancy');
  }

  Widget buildProfileUpdateBanner(BuildContext context) {
    final String message;
    if (daysSinceHpht < 0) {
      message = 'Tanggal HPHT Bunda belum terlewati. Periksa kembali profil kehamilan '
          'agar pemantauan sesuai usia kandungan.';
    } else {
      final hpl = hplDate == null ? '' : ' (${DateFormat('d MMMM yyyy', 'id_ID').format(hplDate!)})';
      final days = NumberFormat.decimalPattern('id_ID').format(daysSinceHpht - totalDays);
      message = 'HPL Bunda$hpl sudah lewat $days hari. Jika Bunda sedang hamil lagi, '
          'perbarui profil kehamilan agar pemantauan sesuai usia kandungan.';
    }
    return Container(
      width: double.infinity,
      padding: EdgeInsets.all(4.4.w),
      decoration: BoxDecoration(
        color: Theme.of(context).primaryColor.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Theme.of(context).primaryColorLight),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Image.asset('images/ic_info.png', height: 4.4.w),
              SizedBox(width: 2.2.w),
              Expanded(
                child: Text(
                  'Profil kehamilan perlu diperbarui',
                  style: TextStyle(
                    fontSize: 11.0.sp,
                    fontWeight: FontWeight.w700,
                    color: Theme.of(context).colorScheme.background,
                  ),
                ),
              ),
            ],
          ),
          SizedBox(height: 2.2.w),
          Text(
            message,
            style: TextStyle(
              fontSize: 10.0.sp,
              height: 1.4,
              color: Theme.of(context).primaryColorDark,
            ),
          ),
          SizedBox(height: 3.3.w),
          Align(
            alignment: Alignment.centerRight,
            child: InkWell(
              onTap: openProfileUpdate,
              borderRadius: BorderRadius.circular(20),
              child: Container(
                padding: EdgeInsets.symmetric(horizontal: 4.4.w, vertical: 2.2.w),
                decoration: BoxDecoration(
                  color: Theme.of(context).primaryColor,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Text(
                  'Perbarui Profil',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 10.0.sp,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    // Touch the lazy futures so all loads start together.
    futTimeline; futArticle; futUser; checklistFuture;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: PopScope(
        canPop: false,
        onPopInvokedWithResult: (didPop, result) async {
          if (didPop) return;
          Navigator.pushNamedAndRemoveUntil(context, '/home', (route) => true);
        },
        child: FutureBuilder(
          future: futTimeline,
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
              document = snapshot.data!.docs;
            }
            return FutureBuilder(
              future: futArticle,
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
                  if (listArticle == null) { // shuffle once, not on every week swipe
                    listArticle = List.of(snapshot.data as List<Article>)..shuffle();
                  }
                }
                return FutureBuilder(
                  future: futUser,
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
                      dbProfile = snapshot.data as List?;

                      if (firstBuild) {
                        if (dbProfile![0]['basecount'] == '') {
                          if (prefs.getBasecount != '') {
                            DateTime hpht = DateTime(
                                int.parse(prefs.getHPHT.substring(4, 8)),
                                int.parse(prefs.getHPHT.substring(2, 4)),
                                int.parse(prefs.getHPHT.substring(0, 2))
                            );
                            DateTime hpl = DateTime(
                                int.parse(prefs.getHPL.substring(4, 8)),
                                int.parse(prefs.getHPL.substring(2, 4)),
                                int.parse(prefs.getHPL.substring(0, 2))
                            );
                            currentPage = (DateTime
                                .now()
                                .difference(hpht)
                                .inDays);
                            daysSinceHpht = currentPage;
                            hplDate = hpl;
                            // The timeline only covers day 0..286; HPL long past or HPHT in the future would overflow.
                            currentPage = currentPage.clamp(0, document!.length - 1);
                            pageController =
                                PageController(initialPage: currentPage);
                            totalDays = (hpl
                                .difference(hpht)
                                .inDays);
                          }
                        } else {
                          DateTime hpht = DateTime(
                              int.parse(dbProfile![0]['hpht'].substring(0, 4)),
                              int.parse(dbProfile![0]['hpht'].substring(5, 7)),
                              int.parse(dbProfile![0]['hpht'].substring(8, 10))
                          );
                          DateTime hpl = DateTime(
                              int.parse(dbProfile![0]['hpl'].substring(0, 4)),
                              int.parse(dbProfile![0]['hpl'].substring(5, 7)),
                              int.parse(dbProfile![0]['hpl'].substring(8, 10))
                          );
                          currentPage = (DateTime
                              .now()
                              .difference(hpht)
                              .inDays);
                          daysSinceHpht = currentPage;
                          hplDate = hpl;
                          // The timeline only covers day 0..286; HPL long past or HPHT in the future would overflow.
                          currentPage = currentPage.clamp(0, document!.length - 1);
                          pageController =
                              PageController(initialPage: currentPage);
                          totalDays = (hpl
                              .difference(hpht)
                              .inDays);
                        }
                        firstBuild = false;
                      }
                    }
                    return Stack(
                      alignment: AlignmentDirectional.bottomEnd,
                      children: [
                        SingleChildScrollView(
                          physics: BouncingScrollPhysics(),
                          child: Container(
                            width: 100.0.w,
                            color: Colors.white,
                            child: Column(
                              children: [
                                Stack(
                                  children: [
                                    Container(
                                      height: 88.9.w,
                                      decoration: BoxDecoration(
                                        color: Theme.of(context).primaryColor,
                                        borderRadius: BorderRadius.only(
                                          bottomLeft: Radius.circular(60),
                                        ),
                                      ),
                                      child: ClipRRect(
                                        borderRadius: BorderRadius.only(
                                          bottomLeft: Radius.circular(60),
                                        ),
                                        child: PageView.builder(
                                          itemCount: document!.length,
                                          controller: pageController,
                                          onPageChanged: (index) {
                                            setState(() {
                                              currentPage = index;
                                            });
                                          },
                                          itemBuilder: (context, index) {
                                            return Image.network(
                                              document![currentPage].get('image'),
                                              fit: BoxFit.cover,
                                              loadingBuilder: (context, child, loadingProgress) {
                                                if (loadingProgress == null) return child;
                                                return Column(
                                                  mainAxisAlignment: MainAxisAlignment.start,
                                                  children: [
                                                    Padding(
                                                      padding: EdgeInsets.only(top: 15.8.h),
                                                      child: SpinKitPulse(
                                                        color: Colors.white,
                                                      ),
                                                    ),
                                                  ],
                                                );
                                              },
                                            );
                                          },
                                        ),
                                      ),
                                    ),
                                    Container(
                                      height: 85.6.w,
                                      padding: EdgeInsets.only(right: 7.2.w),
                                      child: Row(
                                        mainAxisAlignment: MainAxisAlignment.end,
                                        children: [
                                          Column(
                                            children: [
                                              Padding(
                                                padding: EdgeInsets.only(bottom: 3.6.h),
                                                child: SmoothPageIndicator(
                                                  controller: pageController!,
                                                  count: document!.length,
                                                  effect: ScrollingDotsEffect(
                                                    activeDotColor: Theme.of(context).primaryColor,
                                                    activeDotScale: 1.5,
                                                    dotColor: Colors.white,
                                                    dotHeight: 1.0.w,
                                                    dotWidth: 1.0.w,
                                                    maxVisibleDots: 9,
                                                    spacing: 2.0.w,
                                                  ),
                                                ),
                                              ),
                                            ],
                                            mainAxisAlignment: MainAxisAlignment.end,
                                          ),
                                          SizedBox(width: 14.0.w,),
                                          Column(
                                            mainAxisAlignment: MainAxisAlignment.end,
                                            children: [
                                              Stack(
                                                alignment: AlignmentDirectional.topCenter,
                                                children: [
                                                  Text(
                                                    'Pekan',
                                                    style: TextStyle(
                                                      fontSize: 16.0.sp,
                                                      color: Colors.white,
                                                    ),
                                                  ),
                                                  Padding(
                                                    padding: EdgeInsets.only(top: 1.7.h),
                                                    child: Text(
                                                      document![currentPage].get('week').toString(),
                                                      style: TextStyle(
                                                        fontSize: 60.0.sp,
                                                        fontWeight: FontWeight.w700,
                                                        color: Colors.white,
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                              SizedBox(height: 1.8.h,)
                                            ],
                                          ),
                                          SizedBox(width: 3.8.w,),
                                          Column(
                                            mainAxisAlignment: MainAxisAlignment.end,
                                            children: [
                                              Stack(
                                                alignment: AlignmentDirectional.topCenter,
                                                children: [
                                                  Text(
                                                    'Hari',
                                                    style: TextStyle(
                                                      fontSize: 11.0.sp,
                                                      color: Colors.white,
                                                    ),
                                                  ),
                                                  Padding(
                                                    padding: EdgeInsets.only(top: 1.4.h,),
                                                    child: Text(
                                                      document![currentPage].get('day').toString(),
                                                      style: TextStyle(
                                                        fontSize: 32.0.sp,
                                                        fontWeight: FontWeight.w700,
                                                        color: Theme.of(context).primaryColor,
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                              SizedBox(height: 4.0.h,)
                                            ],
                                          ),
                                          SizedBox(width: 2.8.w,),
                                          Column(
                                            mainAxisAlignment: MainAxisAlignment.end,
                                            children: [
                                              RotatedBox(
                                                quarterTurns: 3,
                                                child: Text(
                                                  'Usia kehamilan',
                                                  style: TextStyle(
                                                    fontSize: 12.0.sp,
                                                    color: Colors.white,
                                                  ),
                                                ),
                                              ),
                                              SizedBox(height: 3.4.h,)
                                            ],
                                          ),
                                        ],
                                      ),
                                    ),
                                  ],
                                ),
                                Padding(
                                  padding: EdgeInsets.symmetric(horizontal: 6.6.w),
                                  child: Column(
                                    children: [
                                      SizedBox(height: 4.4.h,),
                                      if (needsProfileUpdate) ...[
                                        buildProfileUpdateBanner(context),
                                        SizedBox(height: 3.0.h,),
                                      ],
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.start,
                                        crossAxisAlignment: CrossAxisAlignment.center,
                                        children: [
                                          Image.asset(
                                            'images/ic_cal.png',
                                            height: 3.3.w,
                                          ),
                                          SizedBox(width: 1.4.w,),
                                          Text(
                                            'Trimester ' + document![currentPage].get('trimester'),
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w700,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 1.9.h,),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                        children: [
                                          Text(
                                            'Pekan: ' + document![currentPage].get('week').toString() + ' hari ' + document![currentPage].get('day').toString(),
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w400,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                          Text(
                                            (totalDays - hplDay) < 0
                                                ? (hplDay - totalDays).toString() + ' hari melewati HPL'
                                                : ' Insya Allah ' + (totalDays - hplDay).toString() + ' hari menuju HPL',
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w400,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 1.3.h,),
                                      Stack(
                                        alignment: AlignmentDirectional.topStart,
                                        children: [
                                          Padding(
                                            padding: EdgeInsets.only(top: 2.2.w),
                                            child: SizedBox(
                                              width: 100.0.w,
                                              child: FittedBox(
                                                child: LinearPercentIndicator(
                                                  percent: currentPage > totalDays ? 1.0 : currentPage/totalDays,
                                                  width: totalDays.toDouble(),
                                                  lineHeight: 1.4.w,
                                                  progressColor: Theme.of(context).primaryColor,
                                                  backgroundColor: Theme.of(context).dividerColor,
                                                  barRadius: const Radius.circular(16),
                                                  animation: true,
                                                  animationDuration: 3000,
                                                  animateFromLastPercent: true,
                                                  curve: Curves.fastOutSlowIn,
                                                  padding: EdgeInsets.symmetric(horizontal: 0),
                                                ),
                                              ),
                                            ),
                                          ),
                                          Row(
                                            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              RotatedBox(
                                                child: DottedLine(
                                                  dashColor: Theme.of(context).colorScheme.background,
                                                  dashLength: 2.0,
                                                  lineLength: 5.6.w,
                                                  lineThickness: 2,
                                                ),
                                                quarterTurns: 3,
                                              ),
                                              RotatedBox(
                                                child: DottedLine(
                                                  dashColor: Theme.of(context).colorScheme.background,
                                                  dashLength: 2.0,
                                                  lineLength: 5.6.w,
                                                  lineThickness: 2,
                                                ),
                                                quarterTurns: 3,
                                              ),
                                            ],
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 0.9.h,),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                                        children: [
                                          Expanded(
                                            child: Text(
                                              'Trimester\nPertama',
                                              textAlign: TextAlign.center,
                                              style: TextStyle(
                                                fontSize: 10.0.sp,
                                                fontWeight: FontWeight.w400,
                                                color: document![currentPage].get('trimester') == 'Pertama'
                                                    ? Theme.of(context).primaryColor
                                                    : Theme.of(context).colorScheme.background,
                                              ),
                                            ),
                                          ),
                                          Expanded(
                                            child: Text(
                                              'Trimester\nKedua',
                                              textAlign: TextAlign.center,
                                              style: TextStyle(
                                                fontSize: 10.0.sp,
                                                fontWeight: FontWeight.w400,
                                                color: document![currentPage].get('trimester') == 'Kedua'
                                                    ? Theme.of(context).primaryColor
                                                    : Theme.of(context).colorScheme.background,
                                              ),
                                            ),
                                          ),
                                          Expanded(
                                            child: Text(
                                              'Trimester\nKetiga',
                                              textAlign: TextAlign.center,
                                              style: TextStyle(
                                                fontSize: 10.0.sp,
                                                fontWeight: FontWeight.w400,
                                                color: document![currentPage].get('trimester') == 'Ketiga'
                                                    ? Theme.of(context).primaryColor
                                                    : Theme.of(context).colorScheme.background,
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 5.0.h,),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.start,
                                        crossAxisAlignment: CrossAxisAlignment.center,
                                        children: [
                                          Image.asset(
                                            'images/ic_baby.png',
                                            height: 3.3.w,
                                          ),
                                          SizedBox(width: 1.4.w,),
                                          Text(
                                            'Calon Bayi',
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w700,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 1.3.h,),
                                      Container(
                                        width: 100.0.w,
                                        constraints: BoxConstraints(
                                          minHeight: 10.0.h,
                                        ),
                                        decoration: BoxDecoration(
                                          color: Colors.white,
                                          boxShadow: [
                                            BoxShadow(
                                              color: Theme.of(context).shadowColor,
                                              blurRadius: 6,
                                              offset: Offset(0, 3),
                                            ),
                                          ],
                                          borderRadius: BorderRadius.all(
                                            Radius.circular(12),
                                          ),
                                        ),
                                        padding: EdgeInsets.symmetric(vertical: 5.6.w),
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 4.4.w),
                                              child: Row(
                                                children: [
                                                  Container(
                                                    width: 6.6.w,
                                                    height: 6.6.w,
                                                    decoration: BoxDecoration(
                                                        borderRadius: BorderRadius.all(
                                                          Radius.circular(30),
                                                        ),
                                                        color: Theme.of(context).primaryColor
                                                    ),
                                                    child: Center(
                                                      child: SizedBox(
                                                        width: 3.3.w,
                                                        height: 3.3.w,
                                                        child: FittedBox(
                                                          child: Image.asset(
                                                              'images/ic_weight.png'
                                                          ),
                                                        ),
                                                      ),
                                                    ),
                                                  ),
                                                  SizedBox(width: 1.6.w,),
                                                  Text(
                                                    document![currentPage].get('weight'),
                                                    style: TextStyle(
                                                      fontSize: 10.0.sp,
                                                      fontWeight: FontWeight.w700,
                                                      color: Theme.of(context).colorScheme.background,
                                                    ),
                                                  ),
                                                  SizedBox(width: 10.0.w,),
                                                  Container(
                                                    width: 6.6.w,
                                                    height: 6.6.w,
                                                    decoration: BoxDecoration(
                                                        borderRadius: BorderRadius.all(
                                                          Radius.circular(30),
                                                        ),
                                                        color: Theme.of(context).primaryColor
                                                    ),
                                                    child: Center(
                                                      child: SizedBox(
                                                        width: 3.3.w,
                                                        height: 3.3.w,
                                                        child: FittedBox(
                                                          child: Image.asset(
                                                              'images/ic_size.png'
                                                          ),
                                                        ),
                                                      ),
                                                    ),
                                                  ),
                                                  SizedBox(width: 1.6.w,),
                                                  Text(
                                                    document![currentPage].get('size'),
                                                    style: TextStyle(
                                                      fontSize: 10.0.sp,
                                                      fontWeight: FontWeight.w700,
                                                      color: Theme.of(context).colorScheme.background,
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            ),
                                            SizedBox(height: 3.3.w,),
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 4.4.w),
                                              child: Text(
                                                document![currentPage].get('growth_title'),
                                                style: TextStyle(
                                                  fontSize: 13.0.sp,
                                                  fontWeight: FontWeight.w700,
                                                  color: Theme.of(context).colorScheme.background,
                                                ),
                                              ),
                                            ),
                                            SizedBox(height: 1.2.w,),
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 2.35.w),
                                              child: Html(
                                                data: document![currentPage].get('growth_desc'),
                                                style: {
                                                  'body': Style(
                                                    fontSize: FontSize(112, Unit.percent),
                                                    fontWeight: FontWeight.w400,
                                                    color: Theme.of(context).colorScheme.background,
                                                    padding: HtmlPaddings.zero,
                                                    lineHeight: LineHeight.percent(112),
                                                  ),
                                                },
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      SizedBox(height: 1.9.h,),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.start,
                                        crossAxisAlignment: CrossAxisAlignment.center,
                                        children: [
                                          Image.asset(
                                            'images/ic_size_color.png',
                                            width: 3.3.w,
                                          ),
                                          SizedBox(width: 1.4.w,),
                                          Text(
                                            'Ukuran Bayi',
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w700,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 1.3.h,),
                                      Container(
                                        width: 100.0.w,
                                        constraints: BoxConstraints(
                                          minHeight: 10.0.h,
                                        ),
                                        decoration: BoxDecoration(
                                          color: Colors.white,
                                          boxShadow: [
                                            BoxShadow(
                                              color: Theme.of(context).shadowColor,
                                              blurRadius: 6,
                                              offset: Offset(0, 3),
                                            ),
                                          ],
                                          borderRadius: BorderRadius.all(
                                            Radius.circular(12),
                                          ),
                                        ),
                                        padding: EdgeInsets.symmetric(vertical: 5.6.w),
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 4.4.w),
                                              child: Text(
                                                'Ukuran Bayi di Pekan ke ' + document![currentPage].get('week').toString(),
                                                style: TextStyle(
                                                  fontSize: 13.0.sp,
                                                  fontWeight: FontWeight.w700,
                                                  color: Theme.of(context).colorScheme.background,
                                                ),
                                              ),
                                            ),
                                            SizedBox(height: 1.2.w,),
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 2.35.w),
                                              child: Html(
                                                data: document![currentPage].get('size_desc'),
                                                style: {
                                                  'body': Style(
                                                    fontSize: FontSize(112, Unit.percent),
                                                    fontWeight: FontWeight.w400,
                                                    color: Theme.of(context).colorScheme.background,
                                                    padding: HtmlPaddings.zero,
                                                    lineHeight: LineHeight.percent(112),
                                                  ),
                                                },
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      SizedBox(height: 1.9.h,),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.start,
                                        crossAxisAlignment: CrossAxisAlignment.center,
                                        children: [
                                          Image.asset(
                                            'images/ic_tips.png',
                                            width: 2.2.w,
                                          ),
                                          SizedBox(width: 1.4.w,),
                                          Text(
                                            'Tips',
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w700,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                        ],
                                      ),
                                      SizedBox(height: 1.3.h,),
                                      Container(
                                        width: 100.0.w,
                                        constraints: BoxConstraints(
                                          minHeight: 10.0.h,
                                        ),
                                        decoration: BoxDecoration(
                                          color: Colors.white,
                                          boxShadow: [
                                            BoxShadow(
                                              color: Theme.of(context).shadowColor,
                                              blurRadius: 6,
                                              offset: Offset(0, 3),
                                            ),
                                          ],
                                          borderRadius: BorderRadius.all(
                                            Radius.circular(12),
                                          ),
                                        ),
                                        padding: EdgeInsets.symmetric(vertical: 5.6.w),
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 4.4.w),
                                              child: Text(
                                                'Tips Perawatan Diri',
                                                style: TextStyle(
                                                  fontSize: 13.0.sp,
                                                  fontWeight: FontWeight.w700,
                                                  color: Theme.of(context).colorScheme.background,
                                                ),
                                              ),
                                            ),
                                            SizedBox(height: 1.2.w,),
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 2.35.w),
                                              child: Html(
                                                data: document![currentPage].get('self_care'),
                                                style: {
                                                  'body': Style(
                                                    fontSize: FontSize(112, Unit.percent),
                                                    fontWeight: FontWeight.w400,
                                                    color: Theme.of(context).colorScheme.background,
                                                    padding: HtmlPaddings.zero,
                                                    lineHeight: LineHeight.percent(112),
                                                  ),
                                                },
                                              ),
                                            ),
                                            SizedBox(height: 2.5.w,),
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 4.4.w),
                                              child: Text(
                                                'Saran untuk Suami',
                                                style: TextStyle(
                                                  fontSize: 13.0.sp,
                                                  fontWeight: FontWeight.w700,
                                                  color: Theme.of(context).colorScheme.background,
                                                ),
                                              ),
                                            ),
                                            SizedBox(height: 1.2.w,),
                                            Padding(
                                              padding: EdgeInsets.symmetric(horizontal: 2.35.w),
                                              child: Html(
                                                data: document![currentPage].get('partners'),
                                                style: {
                                                  'body': Style(
                                                    fontSize: FontSize(112, Unit.percent),
                                                    fontWeight: FontWeight.w400,
                                                    color: Theme.of(context).colorScheme.background,
                                                    padding: HtmlPaddings.zero,
                                                    lineHeight: LineHeight.percent(112),
                                                  ),
                                                },
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                      SizedBox(height: 1.9.h,),
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.start,
                                        crossAxisAlignment: CrossAxisAlignment.center,
                                        children: [
                                          Image.asset(
                                            'images/ic_article.png',
                                            height: 3.2.w,
                                          ),
                                          SizedBox(width: 1.4.w,),
                                          Text(
                                            'Artikel',
                                            style: TextStyle(
                                              fontSize: 10.0.sp,
                                              fontWeight: FontWeight.w700,
                                              color: Theme.of(context).colorScheme.background,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ],
                                  ),
                                ),
                                SizedBox(height: 1.3.h,),
                                ListView.builder(
                                  shrinkWrap: true,
                                  itemCount: listArticle!.length > 3 ? 3 : listArticle!.length,
                                  physics: NeverScrollableScrollPhysics(),
                                  padding: EdgeInsets.only(top: 0),
                                  itemBuilder: (context, index) {
                                    return Column(
                                      children: [
                                        InkWell(
                                          child: Container(
                                            width: 86.6.w,
                                            decoration: BoxDecoration(
                                                color: Colors.white,
                                                borderRadius: BorderRadius.all(
                                                  Radius.circular(12),
                                                ),
                                                boxShadow: [
                                                  BoxShadow(
                                                    color: Theme.of(context).shadowColor,
                                                    blurRadius: 6.0,
                                                    offset: Offset(0,3),
                                                  ),
                                                ]
                                            ),
                                            child: Column(
                                              crossAxisAlignment: CrossAxisAlignment.start,
                                              children: [
                                                ClipRRect(
                                                  borderRadius: BorderRadius.only(
                                                    topLeft: Radius.circular(12),
                                                    topRight: Radius.circular(12),
                                                  ),
                                                  child: Container(
                                                    child: Image.network(
                                                      listArticle![index].image,
                                                      height: 43.0.w,
                                                      width: 86.6.w,
                                                      fit: BoxFit.cover,
                                                      loadingBuilder: (context, child, loadingProgress) {
                                                        if (loadingProgress == null) return child;
                                                        return SizedBox(
                                                          height: 43.0.w,
                                                          child: Center(
                                                            child: SpinKitPulse(
                                                              color: Colors.white,
                                                            ),
                                                          ),
                                                        );
                                                      },
                                                    ),
                                                    color: Theme.of(context).primaryColor,
                                                  ),
                                                ),
                                                Padding(
                                                  padding: EdgeInsets.fromLTRB(3.8.w,5.0.w,3.8.w,5.6.w),
                                                  child: Text(
                                                    listArticle![index].title,
                                                    style: TextStyle(
                                                      color: Theme.of(context).colorScheme.background,
                                                      fontSize: 13.0.sp,
                                                    ),
                                                  ),
                                                ),
                                              ],
                                            ),
                                          ),
                                          onTap: () {
                                            prefs.setArticleId(listArticle![index].id);
                                            Navigator.pushNamed(context, '/viewarticle');
                                          },
                                        ),
                                        SizedBox(height: 3.8.w,)
                                      ],
                                    );
                                  },
                                ),
                                SizedBox(height: 1.3.h,),
                                Padding(
                                  padding: EdgeInsets.only(left: 6.6.w),
                                  child: Row(
                                    mainAxisAlignment: MainAxisAlignment.start,
                                    crossAxisAlignment: CrossAxisAlignment.center,
                                    children: [
                                      Image.asset(
                                        'images/ic_check.png',
                                        width: 3.3.w,
                                      ),
                                      SizedBox(width: 1.4.w,),
                                      Text(
                                        'Ceklis Bunda di Pekan ' + document![currentPage].get('week').toString(),
                                        style: TextStyle(
                                          fontSize: 10.0.sp,
                                          fontWeight: FontWeight.w700,
                                          color: Theme.of(context).colorScheme.background,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                                SizedBox(height: 2.2.h,),
                                FutureBuilder(
                                  future: checklistFuture,
                                  builder: (context, snapshot) {
                                    if (!snapshot.hasData || snapshot.data == null || snapshot.hasError) {
                                      return SizedBox(
                                        height: 56.0.w,
                                        child: Center(
                                          child: SpinKitPulse(
                                            color: Theme.of(context).colorScheme.background,
                                          ),
                                        ),
                                      );
                                    }
                                    if (snapshot.connectionState == ConnectionState.done) {
                                      checkListData = snapshot.data!.docs;
                                    }
                                    return StatefulBuilder(
                                      builder: (context, setState) {
                                        return FutureBuilder(
                                          future: db.list(document![currentPage].get('week')),
                                          builder: (context, snapshot) {
                                            if (!snapshot.hasData || snapshot.data == null || snapshot.hasError) {
                                              return Shimmer.fromColors(
                                                baseColor: Theme.of(context).secondaryHeaderColor,
                                                highlightColor: Theme.of(context).highlightColor,
                                                child: SingleChildScrollView(
                                                  physics: NeverScrollableScrollPhysics(),
                                                  scrollDirection: Axis.horizontal,
                                                  child: Row(
                                                    children: [
                                                      SizedBox(width: 6.6.w,),
                                                      Container(
                                                        width: 38.0.w,
                                                        height: 56.0.w,
                                                        decoration: BoxDecoration(
                                                          color: Theme.of(context).secondaryHeaderColor,
                                                          borderRadius: BorderRadius.all(
                                                            Radius.circular(12),
                                                          ),
                                                        ),
                                                      ),
                                                      SizedBox(width: 5.6.w,),
                                                      Container(
                                                        width: 38.0.w,
                                                        height: 56.0.w,
                                                        decoration: BoxDecoration(
                                                          color: Theme.of(context).secondaryHeaderColor,
                                                          borderRadius: BorderRadius.all(
                                                            Radius.circular(12),
                                                          ),
                                                        ),
                                                      ),
                                                      SizedBox(width: 5.6.w,),
                                                      Container(
                                                        width: 38.0.w,
                                                        height: 56.0.w,
                                                        decoration: BoxDecoration(
                                                          color: Theme.of(context).secondaryHeaderColor,
                                                          borderRadius: BorderRadius.all(
                                                            Radius.circular(12),
                                                          ),
                                                        ),
                                                      ),
                                                    ],
                                                  ),
                                                ),
                                              );
                                            }
                                            if (snapshot.connectionState == ConnectionState.done) {
                                              print('SQFLite: ' + snapshot.data!.length.toString() + ' records');
                                            }
                                            return SizedBox(
                                              height: 58.0.w,
                                              child: ListView.builder(
                                                itemCount: snapshot.data!.length,
                                                scrollDirection: Axis.horizontal,
                                                physics: BouncingScrollPhysics(),
                                                padding: EdgeInsets.only(left: 6.6.w, right: 1.1.w),
                                                itemBuilder: (context, index) {
                                                  Checklist checkListItem = Checklist.get(snapshot.data![index]);
                                                  return Row(
                                                    children: [
                                                      Padding(
                                                        padding: EdgeInsets.symmetric(vertical: 1.0.w),
                                                        child: InkWell(
                                                          child: Container(
                                                            width: 38.0.w,
                                                            decoration: BoxDecoration(
                                                                color: Theme.of(context).primaryColor,
                                                                borderRadius: BorderRadius.all(
                                                                  Radius.circular(12),
                                                                ),
                                                                boxShadow: [
                                                                  BoxShadow(
                                                                    color: Theme.of(context).shadowColor,
                                                                    blurRadius: 6.0,
                                                                    offset: Offset(0,3),
                                                                  ),
                                                                ]
                                                            ),
                                                            child: Column(
                                                              crossAxisAlignment: CrossAxisAlignment.start,
                                                              children: [
                                                                Stack(
                                                                  alignment: Alignment.topRight,
                                                                  children: [
                                                                    ClipRRect(
                                                                      borderRadius: BorderRadius.only(
                                                                        topLeft: Radius.circular(12),
                                                                        topRight: Radius.circular(12),
                                                                      ),
                                                                      child: Container(
                                                                        child: Image.network(
                                                                          checkListItem.clImage!,
                                                                          height: 40.0.w,
                                                                          fit: BoxFit.cover,
                                                                          loadingBuilder: (context, child, loadingProgress) {
                                                                            if (loadingProgress == null) return child;
                                                                            return SizedBox(
                                                                              height: 40.0.w,
                                                                              child: Center(
                                                                                child: SpinKitPulse(
                                                                                  color: Colors.white,
                                                                                ),
                                                                              ),
                                                                            );
                                                                          },
                                                                        ),
                                                                        color: Theme.of(context).primaryColorLight,
                                                                      ),
                                                                    ),
                                                                    Positioned(
                                                                      top: 2.8.w,
                                                                      right: 2.8.w,
                                                                      child: Container(
                                                                        width: 6.6.w,
                                                                        height: 6.6.w,
                                                                        decoration: BoxDecoration(
                                                                          shape: BoxShape.circle,
                                                                          color: Colors.white,
                                                                        ),
                                                                        child: Center(
                                                                          child: Image.asset(
                                                                            checkListItem.clChecked == 1
                                                                                ? 'images/ic_checkedlist.png'
                                                                                : 'images/ic_unchecklist.png',
                                                                            width: 3.3.w,
                                                                          ),
                                                                        ),
                                                                      ),
                                                                    ),
                                                                  ],
                                                                ),
                                                                Padding(
                                                                  padding: EdgeInsets.fromLTRB(2.2.w,3.0.w,2.2.w,0),
                                                                  child: Text(
                                                                    checkListItem.clTitle!,
                                                                    style: TextStyle(
                                                                      color: Colors.white,
                                                                      fontSize: 12.0.sp,
                                                                      fontWeight: FontWeight.w700,
                                                                    ),
                                                                  ),
                                                                ),
                                                              ],
                                                            ),
                                                          ),
                                                          onTap: () {
                                                            if (checkListItem.clChecked == 1) {
                                                              var checklist = Checklist(
                                                                clId: checkListItem.clId,
                                                                clWeek: checkListItem.clWeek,
                                                                clTitle: checkListItem.clTitle,
                                                                clImage: checkListItem.clImage,
                                                                clChecked: 0,
                                                              );
                                                              db.update(checklist);
                                                            } else {
                                                              var checklist = Checklist(
                                                                clId: checkListItem.clId,
                                                                clWeek: checkListItem.clWeek,
                                                                clTitle: checkListItem.clTitle,
                                                                clImage: checkListItem.clImage,
                                                                clChecked: 1,
                                                              );
                                                              db.update(checklist);
                                                            }
                                                            setState(() {});
                                                          },
                                                        ),
                                                      ),
                                                      SizedBox(width: 5.6.w,)
                                                    ],
                                                  );
                                                },
                                              ),
                                            );
                                          },
                                        );
                                      },
                                    );
                                  },
                                ),
                                SizedBox(height: 11.2.h,),
                              ],
                            ),
                          ),
                        ),
                        Column(
                          children: [
                            SizedBox(height: 5.6.h,),
                            Padding(
                              padding: EdgeInsets.only(right: 6.6.w,),
                              child: Row(
                                mainAxisAlignment: MainAxisAlignment.end,
                                children: [
                                  Visibility(
                                    visible: prefs.getIsSignIn ? true : false,
                                    child: InkWell(
                                      onTap: () {

                                      },
                                      child: Stack(
                                        alignment: AlignmentDirectional.center,
                                        children: [
                                          Opacity(
                                            opacity: .8,
                                            child: Container(
                                              width: 12.5.w,
                                              height: 12.5.w,
                                              decoration: BoxDecoration(
                                                color: Colors.white,
                                                borderRadius: const BorderRadius.all(Radius.circular(30)),
                                                boxShadow: [
                                                  BoxShadow(
                                                    color: Theme.of(context).shadowColor,
                                                    blurRadius: 6.0,
                                                    offset: const Offset(0,3),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ),
                                          SizedBox(
                                            width: 5.6.w,
                                            height: 5.6.w,
                                            child: FittedBox(
                                              child: Image.asset('images/ic_forum_color.png'),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                  SizedBox(width: 2.2.w,),
                                  InkWell(
                                    onTap: () {
                                      Navigator.pushNamed(context, '/features');
                                    },
                                    child: Stack(
                                      alignment: AlignmentDirectional.center,
                                      children: [
                                        Opacity(
                                          opacity: .8,
                                          child: Container(
                                            width: 12.5.w,
                                            height: 12.5.w,
                                            decoration: BoxDecoration(
                                              borderRadius: BorderRadius.all(
                                                Radius.circular(30),
                                              ),
                                              color: Colors.white,
                                              boxShadow: [
                                                BoxShadow(
                                                  blurRadius: 6.0,
                                                  color: Theme.of(context).shadowColor,
                                                  offset: Offset(0, 3),
                                                )
                                              ],
                                            ),
                                          ),
                                        ),
                                        Container(
                                          width: 5.6.w,
                                          height: 5.6.w,
                                          child: FittedBox(
                                            child: Image.asset(
                                              'images/ic_menu.png',
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        Row(
                          children: [
                            Column(
                              children: [
                                InkWell(
                                  onTap: () {
                                    Navigator.pushNamedAndRemoveUntil(context, '/home', (route) => true);
                                  },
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
                                            Icons.close,
                                            color: Colors.white,
                                            size: 7.0.w,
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
                );
              },
            );
          },
        ),
      ),
    );
  }
}