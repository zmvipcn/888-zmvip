package cn.zmvip.z888.ui.social;

import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.View;
import android.widget.ImageView;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.recyclerview.widget.LinearLayoutManager;
import cn.zmvip.z888.BaseActivity;
import androidx.recyclerview.widget.RecyclerView;

import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

import cn.zmvip.z888.R;
import cn.zmvip.z888.api.ApiService;
import cn.zmvip.z888.model.ApiResponse;
import cn.zmvip.z888.model.Notification;
import cn.zmvip.z888.model.TodoItem;
import cn.zmvip.z888.ui.adapter.NotificationAdapter;
import cn.zmvip.z888.ui.adapter.TodoAdapter;

public class NotificationsActivity extends BaseActivity {
    
    private RecyclerView recyclerView;
    private NotificationAdapter notificationAdapter;
    private TodoAdapter todoAdapter;
    private ProgressBar progressBar;
    private TextView tvEmpty;
    private TextView tvTodoTab;
    private TextView tvNotificationTab;
    private TextView tvMarkAllRead;
    private final ExecutorService executorService = Executors.newSingleThreadExecutor();
    private final Handler handler = new Handler(Looper.getMainLooper());
    private int currentTab = 0; // 0: 待办事项, 1: 通知消息
    private List<Notification> currentNotifications = new ArrayList<>();
    private List<TodoItem> currentTodoItems = new ArrayList<>();
    
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_notifications);
        
        try {
            initViews();
            setupTabs();
            setupAdapters();
            loadData();
        } catch (Exception e) {
            e.printStackTrace();
        }
    }
    
    private void initViews() {
        try {
            ImageView ivBack = findViewById(R.id.ivBack);
            if (ivBack != null) {
                ivBack.setOnClickListener(v -> {
                    try {
                        finish();
                    } catch (Exception e) {
                        e.printStackTrace();
                    }
                });
            }
            
            tvMarkAllRead = findViewById(R.id.tvMarkAllRead);
            tvTodoTab = findViewById(R.id.tvTodoTab);
            tvNotificationTab = findViewById(R.id.tvNotificationTab);
            progressBar = findViewById(R.id.progressBar);
            tvEmpty = findViewById(R.id.tvEmpty);
            
            recyclerView = findViewById(R.id.recyclerView);
            if (recyclerView != null) {
                recyclerView.setLayoutManager(new LinearLayoutManager(this));
            }
        } catch (Exception e) {
            e.printStackTrace();
        }
    }
    
    private void setupAdapters() {
        notificationAdapter = new NotificationAdapter();
        notificationAdapter.setOnItemClickListener(notification -> {
            markAsRead(notification);
        });
        
        todoAdapter = new TodoAdapter();
        todoAdapter.setOnTodoItemActionListener(new TodoAdapter.OnTodoItemActionListener() {
            @Override
            public void onAccept(TodoItem item) {
                String type = item.getType();
                int currentUserId = cn.zmvip.z888.utils.PreferenceManager.getUserId();
                
                if ("friend_request".equals(type)) {
                    acceptFriendRequest(item);
                } else if ("transfer_pending".equals(type)) {
                    // 优先使用API返回的isInitiator字段（与网站逻辑一致）
                    boolean isInitiator = item.isInitiator();
                    if (isInitiator) {
                        // 我是发起人，点击撤销
                        cancelTransfer(item);
                    } else {
                        // 我是接收人，点击确认
                        confirmTransfer(item);
                    }
                } else if ("delete_request".equals(type)) {
                    if (item.getDeleteRequesterId() == currentUserId) {
                        // 我是删除请求发起人，点击撤销
                        cancelDeleteTransfer(item);
                    } else {
                        // 我是接收人，点击确认删除
                        confirmDeleteTransfer(item);
                    }
                } else if ("investor_change_request".equals(type)) {
                    if (item.isInitiator()) {
                        // 我是发起人，点击撤销
                        cancelEditInvestorRequest(item);
                    } else {
                        // 我是接收人，点击确认
                        confirmInvestorChange(item);
                    }
                }
            }
            
            @Override
            public void onReject(TodoItem item) {
                String type = item.getType();
                if ("friend_request".equals(type)) {
                    rejectFriendRequest(item);
                } else if ("transfer_pending".equals(type)) {
                    rejectTransfer(item);
                } else if ("delete_request".equals(type)) {
                    cancelDeleteTransfer(item);
                } else if ("investor_change_request".equals(type)) {
                    rejectInvestorChange(item);
                }
            }
            
            @Override
            public void onCancel(TodoItem item) {
                String type = item.getType();
                if ("transfer_pending".equals(type)) {
                    cancelTransfer(item);
                } else if ("delete_request".equals(type)) {
                    cancelDeleteTransfer(item);
                } else if ("investor_change_request".equals(type)) {
                    cancelEditInvestorRequest(item);
                }
            }
        });
    }
    
    private void setupTabs() {
        if (tvTodoTab != null) {
            tvTodoTab.setOnClickListener(v -> switchTab(0));
        }
        if (tvNotificationTab != null) {
            tvNotificationTab.setOnClickListener(v -> switchTab(1));
        }
        if (tvMarkAllRead != null) {
            tvMarkAllRead.setOnClickListener(v -> markAllAsRead());
        }
    }
    
    private void switchTab(int tab) {
        currentTab = tab;
        
        if (tvTodoTab != null) {
            if (tab == 0) {
                tvTodoTab.setTextColor(getResources().getColor(android.R.color.white));
                tvTodoTab.setTypeface(null, android.graphics.Typeface.BOLD);
                tvTodoTab.setBackgroundResource(R.drawable.bg_tab_selected);
            } else {
                tvTodoTab.setTextColor(getResources().getColor(R.color.text_secondary));
                tvTodoTab.setTypeface(null, android.graphics.Typeface.NORMAL);
                tvTodoTab.setBackgroundResource(R.drawable.bg_tab_unselected);
            }
        }
        
        if (tvNotificationTab != null) {
            if (tab == 1) {
                tvNotificationTab.setTextColor(getResources().getColor(android.R.color.white));
                tvNotificationTab.setTypeface(null, android.graphics.Typeface.BOLD);
                tvNotificationTab.setBackgroundResource(R.drawable.bg_tab_selected);
            } else {
                tvNotificationTab.setTextColor(getResources().getColor(R.color.text_secondary));
                tvNotificationTab.setTypeface(null, android.graphics.Typeface.NORMAL);
                tvNotificationTab.setBackgroundResource(R.drawable.bg_tab_unselected);
            }
        }
        
        loadData();
    }
    
    private void loadData() {
        if (progressBar != null) {
            progressBar.setVisibility(View.VISIBLE);
        }
        if (recyclerView != null) {
            recyclerView.setVisibility(View.GONE);
        }
        if (tvEmpty != null) {
            tvEmpty.setVisibility(View.GONE);
        }
        if (tvMarkAllRead != null) {
            tvMarkAllRead.setVisibility(View.GONE);
        }
        
        if (currentTab == 0) {
            loadTodoItems();
        } else {
            loadNotifications();
        }
    }
    
    private void loadTodoItems() {
        executorService.execute(() -> {
            try {
                ApiResponse<List<TodoItem>> response = ApiService.getTodoItems();
                handler.post(() -> {
                    if (progressBar != null) {
                        progressBar.setVisibility(View.GONE);
                    }
                    
                    if (response != null && response.isSuccess() && response.getData() != null) {
                        currentTodoItems = response.getData();
                        updateTodoUI();
                    } else {
                        if (tvEmpty != null) {
                            tvEmpty.setVisibility(View.VISIBLE);
                            tvEmpty.setText("加载失败");
                        }
                    }
                });
            } catch (Exception e) {
                e.printStackTrace();
                handler.post(() -> {
                    if (progressBar != null) {
                        progressBar.setVisibility(View.GONE);
                    }
                    if (tvEmpty != null) {
                        tvEmpty.setVisibility(View.VISIBLE);
                        tvEmpty.setText("加载失败: " + e.getMessage());
                    }
                });
            }
        });
    }
    
    private void loadNotifications() {
        executorService.execute(() -> {
            try {
                ApiResponse<List<Notification>> response = ApiService.getNotifications(1);
                handler.post(() -> {
                    if (progressBar != null) {
                        progressBar.setVisibility(View.GONE);
                    }
                    
                    if (response != null && response.isSuccess() && response.getData() != null) {
                        currentNotifications = response.getData();
                        updateNotificationUI();
                    } else {
                        if (tvEmpty != null) {
                            tvEmpty.setVisibility(View.VISIBLE);
                            tvEmpty.setText("加载失败");
                        }
                    }
                });
            } catch (Exception e) {
                e.printStackTrace();
                handler.post(() -> {
                    if (progressBar != null) {
                        progressBar.setVisibility(View.GONE);
                    }
                    if (tvEmpty != null) {
                        tvEmpty.setVisibility(View.VISIBLE);
                        tvEmpty.setText("加载失败: " + e.getMessage());
                    }
                });
            }
        });
    }
    
    private void updateTodoUI() {
        if (currentTodoItems.isEmpty()) {
            if (tvEmpty != null) {
                tvEmpty.setVisibility(View.VISIBLE);
                tvEmpty.setText("暂无待办事项");
            }
            if (recyclerView != null) {
                recyclerView.setVisibility(View.GONE);
            }
        } else {
            if (tvEmpty != null) {
                tvEmpty.setVisibility(View.GONE);
            }
            if (recyclerView != null) {
                recyclerView.setVisibility(View.VISIBLE);
                recyclerView.setAdapter(todoAdapter);
            }
            if (todoAdapter != null) {
                todoAdapter.setData(currentTodoItems);
            }
        }
    }
    
    private void updateNotificationUI() {
        if (currentNotifications.isEmpty()) {
            if (tvEmpty != null) {
                tvEmpty.setVisibility(View.VISIBLE);
                tvEmpty.setText("暂无通知消息");
            }
            if (recyclerView != null) {
                recyclerView.setVisibility(View.GONE);
            }
        } else {
            if (tvEmpty != null) {
                tvEmpty.setVisibility(View.GONE);
            }
            if (recyclerView != null) {
                recyclerView.setVisibility(View.VISIBLE);
                recyclerView.setAdapter(notificationAdapter);
            }
            if (notificationAdapter != null) {
                notificationAdapter.setData(currentNotifications);
            }
        }
        
        boolean hasUnread = false;
        for (Notification notification : currentNotifications) {
            if (!notification.isRead()) {
                hasUnread = true;
                break;
            }
        }
        if (tvMarkAllRead != null) {
            tvMarkAllRead.setVisibility(hasUnread ? View.VISIBLE : View.GONE);
        }
    }
    
    private void acceptFriendRequest(TodoItem item) {
        executorService.execute(() -> {
            try {
                ApiResponse<Object> response = ApiService.friends("accept_friend_request", item.getId());
                handler.post(() -> {
                    if (response != null && response.isSuccess()) {
                        Toast.makeText(this, "已同意好友申请！", Toast.LENGTH_SHORT).show();
                        loadData();
                    } else {
                        Toast.makeText(this, "操作失败", Toast.LENGTH_SHORT).show();
                    }
                });
            } catch (Exception e) {
                e.printStackTrace();
                handler.post(() -> {
                    Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                });
            }
        });
    }
    
    private void rejectFriendRequest(TodoItem item) {
        executorService.execute(() -> {
            try {
                ApiResponse<Object> response = ApiService.friends("reject_friend_request", item.getId());
                handler.post(() -> {
                    if (response != null && response.isSuccess()) {
                        Toast.makeText(this, "已拒绝好友申请！", Toast.LENGTH_SHORT).show();
                        loadData();
                    } else {
                        Toast.makeText(this, "操作失败", Toast.LENGTH_SHORT).show();
                    }
                });
            } catch (Exception e) {
                e.printStackTrace();
                handler.post(() -> {
                    Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                });
            }
        });
    }
    
    private void confirmTransfer(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码确认转账", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.confirmTransfer(item.getTransferId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已确认转账！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }

    private void rejectTransfer(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码拒绝申请", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.rejectTransfer(item.getTransferId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已拒绝该申请！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }

    private void confirmDeleteTransfer(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码确认删除", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.confirmDeleteTransfer(item.getTransferId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已删除转账记录！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }
    
    private void cancelTransfer(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码撤销转账", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.cancelTransfer(item.getTransferId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已撤销转账！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }
    
    private void cancelDeleteTransfer(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码撤销删除申请", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.cancelDeleteRequest(item.getTransferId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已撤销删除申请！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }
    
    private void confirmInvestorChange(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码确认变更请求", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.confirmInvestorChange(item.getChangeRequestId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已确认变更请求！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }
    
    private void rejectInvestorChange(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码拒绝变更请求", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.rejectInvestorChange(item.getChangeRequestId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已拒绝变更请求！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }
    
    private void cancelEditInvestorRequest(TodoItem item) {
        showSecondPasswordDialog("请输入二次密码撤销变更请求", secondPassword -> {
            executorService.execute(() -> {
                try {
                    ApiResponse<Object> response = ApiService.cancelEditRequest(item.getChangeRequestId(), secondPassword);
                    handler.post(() -> {
                        if (response != null && response.isSuccess()) {
                            Toast.makeText(this, "已撤销变更请求！", Toast.LENGTH_SHORT).show();
                            loadData();
                        } else {
                            Toast.makeText(this, response != null ? response.getMessage() : "操作失败", Toast.LENGTH_SHORT).show();
                        }
                    });
                } catch (Exception e) {
                    e.printStackTrace();
                    handler.post(() -> {
                        Toast.makeText(this, "网络错误: " + e.getMessage(), Toast.LENGTH_SHORT).show();
                    });
                }
            });
        });
    }
    
    private void showSecondPasswordDialog(String title, SecondPasswordCallback callback) {
        android.view.View dialogView = getLayoutInflater().inflate(R.layout.dialog_second_password, null);
        android.widget.TextView tvTitle = dialogView.findViewById(R.id.tvTitle);
        com.google.android.material.textfield.TextInputEditText etSecondPassword = dialogView.findViewById(R.id.etSecondPassword);
        android.widget.Button btnCancel = dialogView.findViewById(R.id.btnCancel);
        android.widget.Button btnConfirm = dialogView.findViewById(R.id.btnConfirm);
        
        tvTitle.setText(title);
        
        android.app.AlertDialog dialog = new android.app.AlertDialog.Builder(this)
                .setView(dialogView)
                .create();
        
        btnCancel.setOnClickListener(v -> dialog.dismiss());
        
        btnConfirm.setOnClickListener(v -> {
            String password = etSecondPassword.getText() != null ? etSecondPassword.getText().toString().trim() : "";
            if (password.isEmpty()) {
                Toast.makeText(this, "请输入二次密码", Toast.LENGTH_SHORT).show();
                return;
            }
            dialog.dismiss();
            callback.onPasswordEntered(password);
        });
        
        dialog.show();
    }
    
    private interface SecondPasswordCallback {
        void onPasswordEntered(String password);
    }
    
    private void markAsRead(Notification notification) {
        if (notification.isRead()) {
            return;
        }
        
        executorService.execute(() -> {
            try {
                ApiResponse<Object> response = ApiService.markNotificationRead(notification.getId());
                handler.post(() -> {
                    if (response != null && response.isSuccess()) {
                        notification.setIsRead(1);
                        if (notificationAdapter != null) {
                            notificationAdapter.notifyDataSetChanged();
                        }
                        updateNotificationUI();
                    } else {
                        Toast.makeText(this, "标记已读失败", Toast.LENGTH_SHORT).show();
                    }
                });
            } catch (Exception e) {
                e.printStackTrace();
                handler.post(() -> {
                    Toast.makeText(this, "标记已读失败", Toast.LENGTH_SHORT).show();
                });
            }
        });
    }
    
    private void markAllAsRead() {
        executorService.execute(() -> {
            try {
                ApiResponse<Object> response = ApiService.markAllNotificationsRead();
                handler.post(() -> {
                    if (response != null && response.isSuccess()) {
                        for (Notification notification : currentNotifications) {
                            notification.setIsRead(1);
                        }
                        if (notificationAdapter != null) {
                            notificationAdapter.notifyDataSetChanged();
                        }
                        updateNotificationUI();
                        Toast.makeText(this, "已全部标记为已读", Toast.LENGTH_SHORT).show();
                    } else {
                        Toast.makeText(this, "标记已读失败", Toast.LENGTH_SHORT).show();
                    }
                });
            } catch (Exception e) {
                e.printStackTrace();
                handler.post(() -> {
                    Toast.makeText(this, "标记已读失败", Toast.LENGTH_SHORT).show();
                });
            }
        });
    }
    
    @Override
    protected void onDestroy() {
        super.onDestroy();
        executorService.shutdown();
    }
}
