import 'package:flutter/material.dart';
import 'package:flutter_html/flutter_html.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';
import 'package:sahabat_bumil_v2/main.dart';
import 'package:sahabat_bumil_v2/utils/articles.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';

class ViewArticle extends StatefulWidget {
  @override
  _ViewArticleState createState() => _ViewArticleState();
}

class _ViewArticleState extends State<ViewArticle> {
  List<Article>? document, related;

  // The article and the related list are requested at the same time.
  late Future futArticle, futRelated;

  @override
  void initState() {
    super.initState();
    final id = prefs.getArticleId;
    futArticle = ArticleRepo.all().then((all) => all.where((a) => a.id == id).toList());
    futRelated = ArticleRepo.all().then((all) => all.where((a) => a.id != id).toList());
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: FutureBuilder(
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
            document = snapshot.data as List<Article>;
          }
          if (document!.isEmpty) {
            // Removed or hidden in the admin since the list was loaded.
            return Center(
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: 10.0.w),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('Artikel ini sudah tidak tersedia.', textAlign: TextAlign.center),
                    TextButton(onPressed: () => Navigator.pop(context), child: Text('Kembali')),
                  ],
                ),
              ),
            );
          }
          return FutureBuilder(
              future: futRelated,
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
                  if (related == null) { // shuffle once, not on every rebuild
                    related = List.of(snapshot.data as List<Article>)..shuffle();
                  }
                }
                return Stack(
                  alignment: AlignmentDirectional.bottomStart,
                  children: [
                    SingleChildScrollView(
                      physics: BouncingScrollPhysics(),
                      child: Container(
                        width: 100.0.w,
                        color: Colors.white,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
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
                                child: Image.network(
                                  document![0].image,
                                  height: 74.0.h,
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
                                ),
                              ),
                            ),
                            SizedBox(height: 4.4.h,),
                            Padding(
                              padding:
                              EdgeInsets.symmetric(horizontal: 6.6.w),
                              child: Text(
                                document![0].title,
                                style: TextStyle(
                                  fontSize: 20.0.sp,
                                  fontWeight: FontWeight.w700,
                                  color: Theme.of(context).colorScheme.background,
                                ),
                              ),
                            ),
                            SizedBox(
                              height: 1.9.h,
                            ),
                            Padding(
                              padding: EdgeInsets.symmetric(horizontal: 5.0.w),
                              child: Html(
                                data: document![0].content,
                                style: {
                                  'body': Style(
                                    fontSize: FontSize(1, Unit.rem),
                                    fontWeight: FontWeight.w400,
                                    color: Colors.black,
                                    padding: HtmlPaddings.zero,
                                    lineHeight: LineHeight.rem(1.1875),
                                  ),
                                  'h1': Style(
                                    color:
                                    Theme.of(context).colorScheme.background,
                                    fontSize: FontSize(1.5, Unit.rem),
                                    lineHeight: LineHeight.rem(1),
                                  ),
                                  'h2': Style(
                                    color: Theme.of(context).primaryColor,
                                    lineHeight: LineHeight.rem(1),
                                  ),
                                  'h3': Style(
                                      textAlign: TextAlign.right,
                                      fontFamily: 'Uthmanic'
                                  ),
                                  'li': Style(
                                    padding: HtmlPaddings.only(left: 0),
                                  ),
                                  'a': Style(
                                    color: Theme.of(context).primaryColor,
                                  ),
                                },
                                onLinkTap: (url, attributes, element) async {
                                  if (url == null) return;
                                  final uri = Uri.parse(url);
                                  if (await canLaunchUrl(uri)) {
                                    await launchUrl(uri);
                                  } else {
                                    throw 'Could not launch &url';
                                  }
                                },
                              ),
                            ),
                            SizedBox(height: 4.4.h,),
                            Padding(
                              padding:
                              EdgeInsets.symmetric(horizontal: 6.6.w),
                              child: Row(
                                mainAxisAlignment: MainAxisAlignment.start,
                                crossAxisAlignment:
                                CrossAxisAlignment.center,
                                children: [
                                  Image.asset(
                                    'images/ic_article.png',
                                    height: 3.2.w,
                                  ),
                                  SizedBox(
                                    width: 1.4.w,
                                  ),
                                  Text(
                                    'Artikel lainnya',
                                    style: TextStyle(
                                      fontSize: 10.0.sp,
                                      fontWeight: FontWeight.w700,
                                      color:
                                      Theme.of(context).colorScheme.background,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            SizedBox(height: 2.8.h,),
                            SizedBox(
                              height: 66.0.w,
                              child: ListView.builder(
                                shrinkWrap: true,
                                scrollDirection: Axis.horizontal,
                                itemCount:
                                related!.length > 3 ? 3 : related!.length,
                                physics: BouncingScrollPhysics(),
                                padding: EdgeInsets.only(
                                    top: 0, left: 6.6.w, right: 1.1.w),
                                itemBuilder: (context, index) {
                                  return Row(
                                    children: [
                                      Padding(
                                        padding: EdgeInsets.symmetric(
                                            vertical: 1.0.w),
                                        child: InkWell(
                                          child: Container(
                                            width: 86.6.w,
                                            decoration: BoxDecoration(
                                                color: Colors.white,
                                                borderRadius:
                                                BorderRadius.all(
                                                  Radius.circular(12),
                                                ),
                                                boxShadow: [
                                                  BoxShadow(
                                                    color: Theme.of(context)
                                                        .shadowColor,
                                                    blurRadius: 6.0,
                                                    offset: Offset(0, 3),
                                                  ),
                                                ]),
                                            child: Column(
                                              crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                              children: [
                                                ClipRRect(
                                                  borderRadius:
                                                  BorderRadius.only(
                                                    topLeft:
                                                    Radius.circular(12),
                                                    topRight:
                                                    Radius.circular(12),
                                                  ),
                                                  child: Container(
                                                    child: Image.network(
                                                      related![index].image,
                                                      height: 43.0.w,
                                                      width: 86.6.w,
                                                      fit: BoxFit.cover,
                                                      loadingBuilder: (context,
                                                          child,
                                                          loadingProgress) {
                                                        if (loadingProgress ==
                                                            null)
                                                          return child;
                                                        return SizedBox(
                                                          height: 43.0.w,
                                                          child: Center(
                                                            child:
                                                            SpinKitPulse(
                                                              color: Colors
                                                                  .white,
                                                            ),
                                                          ),
                                                        );
                                                      },
                                                    ),
                                                    color: Theme.of(context)
                                                        .primaryColor,
                                                  ),
                                                ),
                                                Padding(
                                                  padding:
                                                  EdgeInsets.fromLTRB(
                                                      3.8.w,
                                                      5.0.w,
                                                      3.8.w,
                                                      5.6.w),
                                                  child: Text(
                                                    related![index].title,
                                                    // The card has a fixed height: room for two lines.
                                                    maxLines: 2,
                                                    overflow: TextOverflow.ellipsis,
                                                    style: TextStyle(
                                                      color: Theme.of(
                                                          context)
                                                          .colorScheme.background,
                                                      fontSize: 13.0.sp,
                                                    ),
                                                  ),
                                                ),
                                              ],
                                            ),
                                          ),
                                          onTap: () {
                                            prefs.setArticleId(
                                                related![index].id);
                                            Navigator.pushNamed(
                                                context, '/viewarticle');
                                          },
                                        ),
                                      ),
                                      SizedBox(
                                        width: 3.9.w,
                                      )
                                    ],
                                  );
                                },
                              ),
                            ),
                            SizedBox(height: 12.5.h,),
                          ],
                        ),
                      ),
                    ),
                    Row(
                      children: [
                        Column(
                          children: [
                            InkWell(
                              onTap: () {
                                Navigator.pop(context);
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
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              SizedBox(
                                height: 15.0.h,
                                child: Stack(
                                  alignment: AlignmentDirectional.bottomCenter,
                                  children: [
                                    SizedBox(
                                      height: 19.0.w,
                                      child: Padding(
                                        padding: EdgeInsets.only(right: 6.6.w,),
                                        child: InkWell(
                                          onTap: () {
                                            final box = context.findRenderObject() as RenderBox;
                                            SharePlus.instance.share(
                                              ShareParams(
                                                text: document![0].share.isNotEmpty ? document![0].share : document![0].title,
                                                sharePositionOrigin: box.localToGlobal(Offset.zero) & box.size,
                                              ),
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
                                                    'images/ic_share.png',
                                                  ),
                                                ),
                                              ),
                                            ],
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
                  ],
                );
              });
        },
      ),
    );
  }
}
