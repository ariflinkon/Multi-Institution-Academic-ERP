package net.geckox.academy;

import android.Manifest;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.os.Build;
import androidx.core.app.NotificationCompat;
import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Asks the server for news while the app is closed. Android lets an app do that every quarter of an hour, more seldom when it is not used; no push company is
 * needed and none learns who is absent.
 */
public class NewsJob extends JobService {

    private static final int ID = 7;
    private Thread work;

    static SharedPreferences kept(Context context) {
        return context.getSharedPreferences("news", Context.MODE_PRIVATE);
    }

    static void start(Context context) {
        JobScheduler jobs = (JobScheduler) context.getSystemService(Context.JOB_SCHEDULER_SERVICE);
        jobs.schedule(new JobInfo.Builder(ID, new ComponentName(context, NewsJob.class)).setPeriodic(15 * 60 * 1000L).setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY).build());
    }

    static void stop(Context context) {
        ((JobScheduler) context.getSystemService(Context.JOB_SCHEDULER_SERVICE)).cancel(ID);
        kept(context).edit().clear().apply();
    }

    @Override
    public boolean onStartJob(JobParameters job) {
        work = new Thread(() -> {
            try {
                ask();
            } catch (Exception silent) {
                // No internet, or the server is busy: the next quarter of an hour asks again.
            }
            jobFinished(job, false);
        });
        work.start();
        return true;
    }

    @Override
    public boolean onStopJob(JobParameters job) {
        if (work != null) work.interrupt();
        return false;
    }

    private void ask() throws Exception {
        String url = kept(this).getString("url", null);
        String key = kept(this).getString("key", null);
        if (url == null || key == null) return;
        HttpURLConnection line = (HttpURLConnection) new URL(url + "/api/fetch").openConnection();
        line.setConnectTimeout(8000);
        line.setReadTimeout(12000);
        line.setRequestProperty("Accept", "application/json");
        line.setRequestProperty("X-Academy", "1");
        line.setRequestProperty("X-Academy-App", "1");
        line.setRequestProperty("Authorization", "Bearer " + key);
        try {
            if (line.getResponseCode() == 401) stop(this);
            if (line.getResponseCode() != 200) return;
            ByteArrayOutputStream all = new ByteArrayOutputStream();
            try (InputStream in = line.getInputStream()) {
                byte[] some = new byte[4096];
                for (int n; (n = in.read(some)) > 0; ) all.write(some, 0, n);
            }
            JSONArray news = new JSONObject(all.toString(StandardCharsets.UTF_8.name())).getJSONArray("news");
            for (int i = 0; i < news.length(); i++) show(news.getJSONObject(i));
        } finally {
            line.disconnect();
        }
    }

    private void show(JSONObject one) {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return;
        NotificationManager board = (NotificationManager) getSystemService(Context.NOTIFICATION_SERVICE);
        board.createNotificationChannel(new NotificationChannel("news", getString(R.string.app_name), NotificationManager.IMPORTANCE_HIGH));
        Intent open = new Intent(this, MainActivity.class).putExtra("link", one.optString("link", "/")).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP);
        int id = one.optInt("id", 1);
        PendingIntent tap = PendingIntent.getActivity(this, id, open, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        String body = one.optString("body");
        board.notify(id, new NotificationCompat.Builder(this, "news").setSmallIcon(R.drawable.ic_news).setColor(getColor(R.color.brand)).setContentTitle(one.optString("title")).setContentText(body)
            .setStyle(new NotificationCompat.BigTextStyle().bigText(body)).setAutoCancel(true).setContentIntent(tap).build());
    }
}
