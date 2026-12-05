import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';
import 'package:sahabat_bumil_v2/widgets/photo_preview.dart';
import 'package:sahabat_bumil_v2/widgets/link_text.dart';
import 'package:http/http.dart' as http;
import '../../main.dart';

class QuestionView extends StatefulWidget {
  const QuestionView({Key? key}) : super(key: key);

  @override
  State<QuestionView> createState() => _QuestionViewState();
}

class _QuestionViewState extends State<QuestionView> {
  List? dbQuestion, dbReply;
  var comment = TextEditingController();
  final picker = ImagePicker();
  File? img;
  int numLines = 0;
  bool isSending = false;

  void showMessage(String text) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  Future getQuestion() async {
    var url = Uri.parse('https://sahabataqiqah.co.id/sahabat_bumil/api/get_single_question.php?id=${prefs.getQuestionId}');
    var response = await http.get(url);
    return json.decode(response.body);
  }

  Future getReply(String? id) async {
    var url = Uri.parse('https://sahabataqiqah.co.id/sahabat_bumil/api/get_reply.php?id=$id');
    var response = await http.get(url);
    return json.decode(response.body);
  }

  Future pickImg() async {
    var picked = await picker.pickImage(
      source: ImageSource.gallery,
      // Plenty for a phone screen; keeps camera photos small enough to upload quickly.
      maxHeight: 1600,
      maxWidth: 1600,
      imageQuality: 85,
    );
    if (picked == null) return; // user cancelled
    setState(() {
      img = File(picked.path);
    });
  }

  Future addReply(int readed) async {
    if (isSending || (comment.text.trim().isEmpty && img == null)) return;
    setState(() => isSending = true);
    String? error;
    try {
      var url = Uri.parse('https://sahabataqiqah.co.id/sahabat_bumil/api/add_reply.php');
      var req = http.MultipartRequest('POST', url);
      req.fields['phone'] = prefs.getPhone;
      req.fields['question'] = prefs.getQuestionId;
      req.fields['comment'] = comment.text;
      req.fields['date'] = DateFormat('d MMM yyyy HH:mm', 'id_ID').format(DateTime.now());
      req.fields['readed'] = readed.toString();
      if (img != null) {
        var pic = await http.MultipartFile.fromPath('image', img!.path);
        req.files.add(pic);
      }
      var response = await req.send().timeout(const Duration(seconds: 60));
      final body = await response.stream.bytesToString();
      if (response.statusCode != 200) {
        error = body.contains('Foto')
            ? 'Foto tidak dapat dikirim. Pilih foto lain (JPG atau PNG).'
            : 'Balasan gagal dikirim. Silakan coba lagi.';
      }
    } catch (_) {
      error = 'Tidak dapat terhubung ke server. Periksa koneksi internet Bunda.';
    }
    if (!mounted) return;
    setState(() {
      isSending = false;
      if (error == null) {
        reloadReplies();
        img = null;
        comment.text = '';
        FocusManager.instance.primaryFocus?.unfocus();
      }
    });
    if (error != null) showMessage(error);
  }

  Future updRead() async {
    var url = Uri.parse('https://sahabataqiqah.co.id/sahabat_bumil/api/upd_read_notification.php?id=${prefs.getQuestionId}&phone=${prefs.getPhone}');
    var response = await http.get(url);
    return response.body; // plain-text reply ("Record updated successfully"), not JSON
  }

  /// Marks a reply as deleted; true when the server confirmed it.
  /// (The endpoint answers with plain text, not JSON.)
  Future<bool> updDeletedReply(String? id) async {
    try {
      var url = Uri.parse('https://sahabataqiqah.co.id/sahabat_bumil/api/upd_deleted_reply.php?id=$id');
      var response = await http.get(url).timeout(const Duration(seconds: 30));
      return response.statusCode == 200 && response.body.contains('successfully');
    } catch (_) {
      return false;
    }
  }

  Future<bool> delQuestion() async {
    try {
      var url = 'https://sahabataqiqah.co.id/sahabat_bumil/api/del_question.php';
      var res = await http.post(Uri.parse(url), body: {
        'id' : prefs.getQuestionId,
      }).timeout(const Duration(seconds: 30));
      var url2 = 'https://sahabataqiqah.co.id/sahabat_bumil/api/del_reply.php';
      await http.post(Uri.parse(url2), body: {
        'id' : prefs.getQuestionId,
      }).timeout(const Duration(seconds: 30));
      return res.statusCode == 200;
    } catch (_) {
      return false;
    }
  }

  // Kept between rebuilds (keyboard, typing, picking a photo) so they don't
  // trigger new requests; reloadReplies() refreshes after a change.
  late Future futQuestion, futReply;

  void reloadReplies() {
    futReply = getReply(prefs.getQuestionId);
  }

  @override
  void initState() {
    super.initState();

    updRead();
    futQuestion = getQuestion();
    futReply = getReply(prefs.getQuestionId);
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) async {
        if (didPop) return;
        Navigator.pushNamedAndRemoveUntil(context, prefs.getBackRoute, (route) => true);
      },
      child: Scaffold(
        body: FutureBuilder(
          future: futQuestion,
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
              dbQuestion = snapshot.data as List?;
            }
            return FutureBuilder(
              future: futReply,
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
                  dbReply = snapshot.data as List?;
                }
                return Stack(
                  children: [
                    SingleChildScrollView(
                      reverse: true,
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
                                  'Forum',
                                  style: TextStyle(
                                    fontSize: 24.0.sp,
                                    fontWeight: FontWeight.w700,
                                    color: Theme.of(context).colorScheme.background,
                                  ),
                                ),
                                SizedBox(height: 1.9.h,),
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.start,
                                  crossAxisAlignment: CrossAxisAlignment.center,
                                  children: [
                                    Image.asset(
                                      'images/ic_forum_color.png',
                                      height: 3.3.w,
                                    ),
                                    SizedBox(width: 1.4.w,),
                                    Text(
                                      'Ada persoalan? Diskusikan dengan pengguna lain',
                                      style: TextStyle(
                                        fontSize: 10.0.sp,
                                        fontWeight: FontWeight.w700,
                                        color: Theme.of(context).colorScheme.background,
                                      ),
                                    ),
                                  ],
                                ),
                                SizedBox(height: 3.1.h,),
                              ],
                            ),
                          ),
                          SizedBox(
                            child: ListView.builder(
                              shrinkWrap: true,
                              itemCount: dbQuestion!.length,
                              physics: const NeverScrollableScrollPhysics(),
                              padding: EdgeInsets.only(top: 0, left: 6.6.w, right: 6.6.w),
                              itemBuilder: (context, index) {
                                return Padding(
                                  padding: EdgeInsets.symmetric(vertical: 1.0.w),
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
                                        dbQuestion![index]['photo'] == '' ? Container() : ClipRRect(
                                          borderRadius:
                                          const BorderRadius.only(
                                            topLeft:
                                            Radius.circular(12),
                                            topRight:
                                            Radius.circular(12),
                                          ),
                                          child: Container(
                                            color: Theme.of(context).primaryColor,
                                            child: PreviewNetworkImage(
                                              dbQuestion![index]['photo'],
                                              height: 43.0.w,
                                              width: 86.6.w,
                                              fit: BoxFit.cover,
                                              loadingBuilder: (context,
                                                  child,
                                                  loadingProgress) {
                                                if (loadingProgress ==
                                                    null) {
                                                  return child;
                                                }
                                                return SizedBox(
                                                  height: 43.0.w,
                                                  child: const Center(
                                                    child:
                                                    SpinKitDoubleBounce(
                                                      color: Colors
                                                          .white,
                                                    ),
                                                  ),
                                                );
                                              },
                                            ),
                                          ),
                                        ),
                                        Padding(
                                          padding: EdgeInsets.fromLTRB(4.4.w, 5.6.w, 4.4.w, 5.6.w),
                                          child: Column(
                                            crossAxisAlignment: CrossAxisAlignment.start,
                                            children: [
                                              Row(
                                                mainAxisAlignment: MainAxisAlignment.end,
                                                children: [
                                                  Text(
                                                    dbQuestion![index]['date'],
                                                    style: TextStyle(
                                                      color: Theme.of(context).unselectedWidgetColor,
                                                      fontSize: 7.0.sp,
                                                    ),
                                                  ),
                                                ],
                                              ),
                                              SizedBox(height: 1.1.w,),
                                              Text(
                                                dbQuestion![index]['title'],
                                                style: TextStyle(
                                                  color: Theme.of(context).colorScheme.background,
                                                  fontSize: 13.0.sp,
                                                  fontWeight: FontWeight.w700,
                                                ),
                                              ),
                                              SizedBox(height: 2.8.w,),
                                              LinkText(
                                                dbQuestion![index]['description'],
                                                style: TextStyle(
                                                  color: Theme.of(context).primaryColorDark,
                                                  fontSize: 13.0.sp,
                                                ),
                                              ),
                                              SizedBox(height: 3.3.w,),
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
                                                        dbQuestion![index]['name'] == '' ? 'Anonymous' : dbQuestion![index]['name'],
                                                        style: TextStyle(
                                                          color: Theme.of(context).colorScheme.background,
                                                          fontSize: 10.0.sp,
                                                          fontWeight: FontWeight.w700,
                                                        ),
                                                      ),
                                                    ],
                                                  ),
                                                  const Expanded(child: SizedBox()),
                                                  FutureBuilder(
                                                    future: futReply, // replies of this same question
                                                    builder: (context, snapshot) {
                                                      if (!snapshot.hasData || snapshot.data == null || snapshot.hasError) {
                                                        return Column(
                                                          mainAxisAlignment: MainAxisAlignment.center,
                                                          children: [
                                                            SpinKitThreeBounce(
                                                              color: Theme.of(context).primaryColor,
                                                              size: 16,
                                                            ),
                                                          ],
                                                        );
                                                      }
                                                      if (snapshot.connectionState == ConnectionState.done) {
                                                        dbReply = snapshot.data as List?;
                                                      }
                                                      return dbReply!.isEmpty ? Container() : Text(
                                                        '${dbReply!.length.toString()} Tanggapan',
                                                        style: TextStyle(
                                                          color: Theme.of(context).colorScheme.background,
                                                          fontSize: 10.0.sp,
                                                        ),
                                                      );
                                                    },
                                                  ),
                                                ],
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                );
                              },
                            ),
                          ),
                          SizedBox(height: 2.5.h,),
                          dbReply!.isEmpty ? Container() : Column(
                            children: [
                              SizedBox(height: 1.9.h,),
                              Padding(
                                padding: EdgeInsets.only(left: 6.7.w,),
                                child: Row(
                                  mainAxisAlignment: MainAxisAlignment.start,
                                  crossAxisAlignment: CrossAxisAlignment.center,
                                  children: [
                                    Image.asset(
                                      'images/ic_forum_color.png',
                                      height: 3.3.w,
                                    ),
                                    SizedBox(width: 1.4.w,),
                                    Text(
                                      'Tanggapan',
                                      style: TextStyle(
                                        fontSize: 10.0.sp,
                                        fontWeight: FontWeight.w700,
                                        color: Theme.of(context).colorScheme.background,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              SizedBox(height: 1.9.h,),
                              SizedBox(
                                child: ListView.builder(
                                  shrinkWrap: true,
                                  itemCount: dbReply!.length,
                                  physics: const NeverScrollableScrollPhysics(),
                                  padding: EdgeInsets.only(top: 0, left: 6.6.w, right: 6.6.w),
                                  itemBuilder: (context, index) {
                                    return Dismissible(
                                      key: Key(dbReply![index].toString()),
                                      confirmDismiss: (direction) async {
                                        if (dbReply![index]['telp'] == prefs.getPhone) {
                                          showModalBottomSheet(
                                            context: context,
                                            shape: const RoundedRectangleBorder(
                                              borderRadius: BorderRadius.only(
                                                topLeft: Radius.circular(40),
                                                topRight: Radius.circular(40),
                                              ),
                                            ),
                                            backgroundColor: Colors.white,
                                            builder: (context) {
                                              return Column(
                                                mainAxisSize: MainAxisSize.min,
                                                crossAxisAlignment: CrossAxisAlignment.end,
                                                children: [
                                                  Padding(
                                                    padding: EdgeInsets.symmetric(horizontal: 7.8.w,),
                                                    child: Column(
                                                      crossAxisAlignment: CrossAxisAlignment.start,
                                                      children: [
                                                        SizedBox(height: 11.1.w,),
                                                        Text(
                                                          'Hapus komentar ini?',
                                                          style: TextStyle(
                                                            fontSize: 23.0.sp,
                                                            color: Colors.black,
                                                            fontWeight: FontWeight
                                                                .w700,
                                                          ),
                                                        ),
                                                        SizedBox(
                                                          height: 3.9.w,),
                                                        Text(
                                                          "Setelah menghapus komentar ini, Bunda tidak dapat "
                                                              "mengembalikannya seperti semula.",
                                                          style: TextStyle(
                                                            fontSize: 13.0.sp,
                                                            color: Colors.black,
                                                          ),
                                                        ),
                                                        SizedBox(
                                                          height: 8.9.w,),
                                                      ],
                                                    ),
                                                  ),
                                                  Stack(
                                                    alignment: AlignmentDirectional.bottomEnd,
                                                    children: [
                                                      InkWell(
                                                        onTap: () async {
                                                          final id = dbReply![index]['id'];
                                                          Navigator.pop(context);
                                                          // Wait for the server before reloading, otherwise the
                                                          // reload can still return the reply as not deleted.
                                                          final ok = await updDeletedReply(id);
                                                          if (!mounted) return;
                                                          if (!ok) showMessage('Pesan gagal dihapus. Silakan coba lagi.');
                                                          setState(reloadReplies);
                                                        },
                                                        child: Stack(
                                                          alignment: AlignmentDirectional.centerEnd,
                                                          children: [
                                                            Container(
                                                              width: 45.0.w,
                                                              height: 20.8.w,
                                                              color: Theme
                                                                  .of(context)
                                                                  .primaryColor,
                                                            ),
                                                            SizedBox(
                                                              width: 34.4.w,
                                                              child: Center(
                                                                child: Text(
                                                                  'Ya',
                                                                  style: TextStyle(
                                                                    color: Colors
                                                                        .white,
                                                                    fontWeight: FontWeight
                                                                        .w500,
                                                                    fontSize: 13.0
                                                                        .sp,
                                                                  ),
                                                                ),
                                                              ),
                                                            ),
                                                          ],
                                                        ),
                                                      ),
                                                      Padding(
                                                        padding: EdgeInsets
                                                            .only(
                                                            right: 34.4.w),
                                                        child: InkWell(
                                                          onTap: () {
                                                            Navigator.pop(context);
                                                          },
                                                          child: Container(
                                                            width: 40.0.w,
                                                            height: 20.8.w,
                                                            decoration: BoxDecoration(
                                                              color: Theme
                                                                  .of(context)
                                                                  .colorScheme
                                                                  .background,
                                                              borderRadius: const BorderRadius
                                                                  .only(
                                                                topLeft: Radius
                                                                    .circular(
                                                                    40),
                                                                bottomRight: Radius
                                                                    .circular(
                                                                    40),
                                                              ),
                                                            ),
                                                            child: Center(
                                                              child: Text(
                                                                'Tidak',
                                                                style: TextStyle(
                                                                  color: Colors
                                                                      .white,
                                                                  fontWeight: FontWeight
                                                                      .w500,
                                                                  fontSize: 13.0
                                                                      .sp,
                                                                ),
                                                              ),
                                                            ),
                                                          ),
                                                        ),
                                                      ),
                                                    ],
                                                  ),
                                                ],
                                              );
                                            },
                                          );
                                        }
                                        return null;
                                      },
                                      child: Column(
                                        children: [
                                          Padding(
                                            padding: EdgeInsets.symmetric(vertical: 1.0.w),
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
                                                                  dbReply![index]['name'] == '' ? 'Anonymous' : dbReply![index]['name'],
                                                                  style: TextStyle(
                                                                    color: Theme.of(context).colorScheme.background,
                                                                    fontSize: 10.0.sp,
                                                                    fontWeight: FontWeight.w700,
                                                                  ),
                                                                ),
                                                              ],
                                                            ),
                                                            const Expanded(child: SizedBox()),
                                                            Text(
                                                              dbReply![index]['date'],
                                                              style: TextStyle(
                                                                color: Theme.of(context).unselectedWidgetColor,
                                                                fontSize: 7.0.sp,
                                                              ),
                                                            ),
                                                          ],
                                                        ),
                                                        SizedBox(height: 3.3.w,),
                                                        dbReply![index]['deleted'] == '1'
                                                            ? Row(
                                                          mainAxisAlignment: MainAxisAlignment.start,
                                                          crossAxisAlignment: CrossAxisAlignment.center,
                                                          children: [
                                                            SizedBox(width: 1.4.w,),
                                                            Image.asset(
                                                              'images/ic_del_msg.png',
                                                              height: 4.4.w,
                                                            ),
                                                            SizedBox(width: 2.4.w,),
                                                            Padding(
                                                              padding: EdgeInsets.only(top: 1.2.w,),
                                                              child: Text(
                                                                'Pesan ini telah dihapus',
                                                                style: TextStyle(
                                                                  fontSize: 13.0.sp,
                                                                  color: Theme.of(context).unselectedWidgetColor,
                                                                  fontStyle: FontStyle.italic,
                                                                ),
                                                              ),
                                                            ),
                                                          ],
                                                        )
                                                            : LinkText(
                                                          dbReply![index]['comment'],
                                                          style: TextStyle(
                                                            color: Theme.of(context).primaryColorDark,
                                                            fontSize: 13.0.sp,
                                                          ),
                                                        ),
                                                      ],
                                                    ),
                                                  ),
                                                  dbReply![index]['photo'] == ''
                                                      ? Container()
                                                      : dbReply![index]['deleted'] == '1'
                                                      ? Container()
                                                      : ClipRRect(
                                                    borderRadius:
                                                    const BorderRadius.only(
                                                      bottomLeft: Radius.circular(12),
                                                      bottomRight: Radius.circular(12),
                                                    ),
                                                    child: Container(
                                                      color: Theme.of(context).primaryColor,
                                                      child: PreviewNetworkImage(
                                                        dbReply![index]['photo'],
                                                        height: 43.0.w,
                                                        width: 86.6.w,
                                                        fit: BoxFit.cover,
                                                        loadingBuilder: (context,
                                                            child,
                                                            loadingProgress) {
                                                          if (loadingProgress ==
                                                              null) {
                                                            return child;
                                                          }
                                                          return SizedBox(
                                                            height: 43.0.w,
                                                            child: const Center(
                                                              child:
                                                              SpinKitDoubleBounce(
                                                                color: Colors
                                                                    .white,
                                                              ),
                                                            ),
                                                          );
                                                        },
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ),
                                          SizedBox(height: 2.5.h,),
                                        ],
                                      ),
                                    );
                                  },
                                ),
                              ),
                            ],
                          ),
                          SizedBox(height: img != null ? 24.8.h : 13.5.h,),
                          SizedBox(height: numLines == 2 ? 3.1.h : 0,),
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
                                Navigator.pushNamedAndRemoveUntil(context, prefs.getBackRoute, (route) => true);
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
                    Column(
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.end,
                          children: [
                            Visibility(
                              visible: dbQuestion![0]['telp'] == prefs.getPhone ? true : false,
                              child: Column(
                                children: [
                                  SizedBox(height: 5.6.h,),
                                  Padding(
                                    padding: EdgeInsets.only(right: 2.2.w,),
                                    child: InkWell(
                                      onTap: () {
                                        showModalBottomSheet(
                                          context: context,
                                          shape: const RoundedRectangleBorder(
                                            borderRadius: BorderRadius.only(
                                              topLeft: Radius.circular(40),
                                              topRight: Radius.circular(40),
                                            ),
                                          ),
                                          backgroundColor: Colors.white,
                                          builder: (context) {
                                            return Column(
                                              mainAxisSize: MainAxisSize.min,
                                              crossAxisAlignment: CrossAxisAlignment.end,
                                              children: [
                                                Padding(
                                                  padding: EdgeInsets.symmetric(
                                                    horizontal: 7.8.w,),
                                                  child: Column(
                                                    crossAxisAlignment: CrossAxisAlignment.start,
                                                    children: [
                                                      SizedBox(height: 11.1.w,),
                                                      Text(
                                                        'Hapus pertanyaan dari Forum?',
                                                        style: TextStyle(
                                                          fontSize: 23.0.sp,
                                                          color: Colors.black,
                                                          fontWeight: FontWeight.w700,
                                                        ),
                                                      ),
                                                      SizedBox(height: 3.9.w,),
                                                      Text(
                                                        "Jika Anda menghapus pertanyaan ini, maka seluruh diskusi "
                                                            "terkait pertanyaan ini akan dihapus.",
                                                        style: TextStyle(
                                                          fontSize: 13.0.sp,
                                                          color: Colors.black,
                                                        ),
                                                      ),
                                                      SizedBox(height: 8.9.w,),
                                                    ],
                                                  ),
                                                ),
                                                Stack(
                                                  alignment: AlignmentDirectional.bottomEnd,
                                                  children: [
                                                    InkWell(
                                                      onTap: () async {
                                                        final navigator = Navigator.of(context);
                                                        // Delete first so the list doesn't still show this question.
                                                        final ok = await delQuestion();
                                                        if (!mounted) return;
                                                        if (!ok) {
                                                          navigator.pop();
                                                          showMessage('Pertanyaan gagal dihapus. Silakan coba lagi.');
                                                          return;
                                                        }
                                                        await navigator.pushReplacementNamed('/questionsList');
                                                      },
                                                      child: Stack(
                                                        alignment: AlignmentDirectional.centerEnd,
                                                        children: [
                                                          Container(
                                                            width: 45.0.w,
                                                            height: 20.8.w,
                                                            color: Theme
                                                                .of(context)
                                                                .primaryColor,
                                                          ),
                                                          SizedBox(
                                                            width: 34.4.w,
                                                            child: Center(
                                                              child: Text(
                                                                'Ya',
                                                                style: TextStyle(
                                                                  color: Colors.white,
                                                                  fontWeight: FontWeight.w500,
                                                                  fontSize: 13.0.sp,
                                                                ),
                                                              ),
                                                            ),
                                                          ),
                                                        ],
                                                      ),
                                                    ),
                                                    Padding(
                                                      padding: EdgeInsets.only(right: 34.4.w),
                                                      child: InkWell(
                                                        onTap: () {
                                                          Navigator.pop(context);
                                                        },
                                                        child: Container(
                                                          width: 40.0.w,
                                                          height: 20.8.w,
                                                          decoration: BoxDecoration(
                                                            color: Theme
                                                                .of(context)
                                                                .colorScheme.background,
                                                            borderRadius: const BorderRadius.only(
                                                              topLeft: Radius.circular(40),
                                                              bottomRight: Radius.circular(40),
                                                            ),
                                                          ),
                                                          child: Center(
                                                            child: Text(
                                                              'Tidak',
                                                              style: TextStyle(
                                                                color: Colors.white,
                                                                fontWeight: FontWeight.w500,
                                                                fontSize: 13.0.sp,
                                                              ),
                                                            ),
                                                          ),
                                                        ),
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                              ],
                                            );
                                          },
                                        );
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
                                                borderRadius: const BorderRadius.all(
                                                  Radius.circular(30),
                                                ),
                                                color: Colors.white,
                                                boxShadow: [
                                                  BoxShadow(
                                                    blurRadius: 6.0,
                                                    color: Theme.of(context).shadowColor,
                                                    offset: const Offset(0, 3),
                                                  )
                                                ],
                                              ),
                                            ),
                                          ),
                                          SizedBox(
                                            width: 5.6.w,
                                            height: 5.6.w,
                                            child: FittedBox(
                                              child: Image.asset(
                                                'images/ic_delete.png',
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Column(
                              children: [
                                SizedBox(height: 5.6.h,),
                                Padding(
                                  padding: EdgeInsets.only(right: 6.6.w,),
                                  child: InkWell(
                                    onTap: () {
                                      if (!prefs.getIsSignIn) {
                                        prefs.setGoRoute('/newquestion');
                                        Navigator.pushNamed(context, '/register');
                                      } else {
                                        Navigator.pushReplacementNamed(context, '/newquestion');
                                      }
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
                                              borderRadius: const BorderRadius.all(
                                                Radius.circular(30),
                                              ),
                                              color: Colors.white,
                                              boxShadow: [
                                                BoxShadow(
                                                  blurRadius: 6.0,
                                                  color: Theme.of(context).shadowColor,
                                                  offset: const Offset(0, 3),
                                                )
                                              ],
                                            ),
                                          ),
                                        ),
                                        SizedBox(
                                          width: 5.6.w,
                                          height: 5.6.w,
                                          child: FittedBox(
                                            child: Image.asset(
                                              'images/ic_plus.png',
                                            ),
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
                        const Expanded(child: SizedBox()),
                        Container(
                          width: 100.0.w,
                          constraints: const BoxConstraints(
                            maxHeight: double.infinity,
                          ),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            boxShadow: [
                              BoxShadow(
                                color: Theme.of(context).shadowColor,
                                blurRadius: 8.0,
                                offset: const Offset(0, 0),
                              ),
                            ],
                          ),
                          child: Column(
                            children: [
                              img != null
                                  ? Container(
                                width: 100.0.w,
                                height: 20.0.w,
                                color: Theme.of(context).highlightColor,
                                child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.end,
                                  children: [
                                    Padding(
                                      padding: EdgeInsets.only(left: 6.7.w, bottom: 4.4.w),
                                      child: Row(
                                        crossAxisAlignment: CrossAxisAlignment.end,
                                        children: [
                                          Image.asset(
                                            'images/ic_image_black.png',
                                            height: 6.7.w,
                                          ),
                                          SizedBox(width: 3.3.w,),
                                          Text(
                                            'Foto',
                                            style: TextStyle(
                                              fontSize: 13.0.sp,
                                              fontWeight: FontWeight.w700,
                                              color: Theme.of(context).primaryColorDark,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                    const Expanded(child: SizedBox()),
                                    Container(
                                      width: 20.0.w,
                                      height: 20.0.w,
                                      color: Theme.of(context).colorScheme.background,
                                      child: PreviewFileImage(
                                        img!,
                                        height: 20.0.w,
                                        width: 20.0.w,
                                        fit: BoxFit.cover,
                                      ),
                                    ),
                                  ],
                                ),
                              )
                                  : Container(),
                              Padding(
                                padding: EdgeInsets.symmetric(vertical: 4.4.w, horizontal: 6.7.w),
                                child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.end,
                                  children: [
                                    Padding(
                                      padding: EdgeInsets.only(bottom: 2.5.w,),
                                      child: InkWell(
                                        onTap: () {
                                          if (!prefs.getIsSignIn) {
                                            prefs.setGoRoute('/questionView');
                                            Navigator.pushNamed(context, '/register');
                                          } else {
                                            pickImg();
                                          }
                                        },
                                        child: Image.asset(
                                          'images/ic_image.png',
                                          height: 6.7.w,
                                        ),
                                      ),
                                    ),
                                    SizedBox(width: 6.7.w,),
                                    Expanded(
                                      child: InkWell(
                                        onTap: () {
                                          if (!prefs.getIsSignIn) {
                                            prefs.setGoRoute('/questionView');
                                            Navigator.pushNamed(context, '/register');
                                          }
                                        },
                                        child: Container(
                                          constraints: const BoxConstraints(
                                            maxHeight: double.infinity,
                                          ),
                                          decoration: BoxDecoration(
                                            color: Colors.white,
                                            borderRadius: const BorderRadius.all(Radius.circular(24)),
                                            border: Border.all(
                                              color: Theme.of(context).primaryColor,
                                            ),
                                          ),
                                          child: Padding(
                                            padding: EdgeInsets.only(left: 4.4.w, right: 15.6.w),
                                            child: Column(
                                              mainAxisAlignment: MainAxisAlignment.end,
                                              children: [
                                                SizedBox(height: 3.3.w,),
                                                InkWell(
                                                  onTap: () {
                                                    if (!prefs.getIsSignIn) {
                                                      prefs.setGoRoute('/questionView');
                                                      Navigator.pushNamed(context, '/register');
                                                    }
                                                  },
                                                  child: TextField(
                                                    controller: comment,
                                                    minLines: 1,
                                                    maxLines: 6,
                                                    keyboardType: TextInputType.multiline,
                                                    textCapitalization: TextCapitalization.sentences,
                                                    enabled: prefs.getIsSignIn ? true : false,
                                                    cursorColor: Colors.black,
                                                    style: TextStyle(
                                                      fontSize: 13.0.sp,
                                                      height: 1.2,
                                                    ),
                                                    decoration: InputDecoration(
                                                      isDense: true,
                                                      contentPadding: EdgeInsets.zero,
                                                      border: InputBorder.none,
                                                      focusedBorder: InputBorder.none,
                                                      hintText: 'Aa',
                                                      hintStyle: TextStyle(
                                                        color: Theme.of(context).shadowColor,
                                                      ),
                                                    ),
                                                  ),
                                                ),
                                                SizedBox(height: 3.3.w,),
                                              ],
                                            ),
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
                      ],
                    ),
                    Column(
                      mainAxisAlignment: MainAxisAlignment.end,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.end,
                          children: [
                            Padding(
                              padding: EdgeInsets.only(right: 10.0.w, bottom: 8.4.w,),
                              child: InkWell(
                                onTap: isSending ? null : () {
                                  if (!prefs.getIsSignIn) {
                                    prefs.setGoRoute('/questionView');
                                    Navigator.pushNamed(context, '/register');
                                  } else {
                                    if (prefs.getPhone == dbQuestion![0]['telp']) {
                                      addReply(1);
                                    } else {
                                      addReply(0);
                                    }
                                  }
                                },
                                child: isSending
                                    ? SizedBox(
                                        width: 4.8.w,
                                        height: 4.8.w,
                                        child: CircularProgressIndicator(
                                          strokeWidth: 2,
                                          color: Theme.of(context).primaryColor,
                                        ),
                                      )
                                    : Image.asset(
                                  'images/ic_send.png',
                                  height: 4.8.w,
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
        ),
      ),
    );
  }
}