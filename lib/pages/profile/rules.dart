import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_html/flutter_html.dart';
import 'package:flutter_spinkit/flutter_spinkit.dart';
import 'package:sahabat_bumil_v2/utils/sizer.dart';
import 'package:http/http.dart' as http;
import 'package:url_launcher/url_launcher.dart';
import 'package:sahabat_bumil_v2/utils/api.dart';

class Rules extends StatefulWidget {
  const Rules({Key? key}) : super(key: key);

  @override
  State<Rules> createState() => _RulesState();
}

class _RulesState extends State<Rules> {
  List? dbRules;

  Future getRules() async {
    var url = apiUri('get_rules.php');
    var response = await http.get(url);
    return json.decode(response.body);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Stack(
        children: [
          FutureBuilder(
            future: getRules(),
            builder: (context, snapshot) {
              if (!snapshot.hasData || snapshot.data == null || snapshot.hasError) {
                return
                  Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      SpinKitPulse(
                        color: Theme.of(context).primaryColor,
                      ),
                    ],
                  );
              }
              if (snapshot.connectionState == ConnectionState.done) {
                dbRules = snapshot.data as List?;
              }
              return SingleChildScrollView(
                physics: const BouncingScrollPhysics(),
                child: Column(
                  children: [
                    Padding(
                      padding: EdgeInsets.symmetric(horizontal: 7.0.w,),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          SizedBox(height: 19.0.h,),
                          Row(
                            children: [
                              Text(
                                'Aturan Penggunaan',
                                style: TextStyle(
                                  fontSize: 24.0.sp,
                                  color: Theme.of(context).colorScheme.background,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ],
                          ),
                          SizedBox(height: 5.3.h,),
                        ],
                      ),
                    ),
                    Padding(
                      padding: EdgeInsets.symmetric(horizontal: 5.0.w),
                      child: Html(
                        data: dbRules![0]['content'],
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
                    SizedBox(height: 11.3.h,),
                  ],
                ),
              );
            },
          ),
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
            onTap: () => Navigator.pop(context),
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
                      size: 5.2.w,
                      color: Colors.white,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
