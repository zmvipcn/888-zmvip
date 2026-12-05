&lt;?php
$file = __DIR__ . '/app/view/transfers/index.html';
$content = file_get_contents($file);

// 在cancelModal后面添加确认和拒绝模态框
$search = '&lt;/div&gt;

&lt;!-- 修改投资人弹窗 --&gt;';
$replace = '&lt;/div&gt;

&lt;!-- 确认转账弹窗 --&gt;
&lt;div class="modal fade" id="confirmTransferModal" tabindex="-1"&gt;
    &lt;div class="modal-dialog"&gt;
        &lt;div class="modal-content"&gt;
            &lt;div class="modal-header"&gt;
                &lt;h5 class="modal-title"&gt;确认申请&lt;/h5&gt;
                &lt;button type="button" class="btn-close" data-bs-dismiss="modal"&gt;&lt;/button&gt;
            &lt;/div&gt;
            &lt;form method="post" id="confirmTransferForm"&gt;
                &lt;input type="hidden" name="action" value="confirm_transfer"&gt;
                &lt;input type="hidden" name="transfer_id" id="confirm_transfer_id" value=""&gt;
                &lt;input type="hidden" name="csrf_token" value="{$csrf_token}"&gt;
                &lt;div class="modal-body"&gt;
                    &lt;p class="mb-3"&gt;确定要确认此申请吗？&lt;/p&gt;
                    &lt;div class="mb-3"&gt;
                        &lt;label class="form-label"&gt;请输入二次密码确认&lt;/label&gt;
                        &lt;input type="password" class="form-control" name="second_password" id="confirm_second_password" placeholder="请输入6位数字二次密码" maxlength="6" required&gt;
                    &lt;/div&gt;
                &lt;/div&gt;
                &lt;div class="modal-footer"&gt;
                    &lt;button type="button" class="btn btn-secondary" data-bs-dismiss="modal"&gt;取消&lt;/button&gt;
                    &lt;button type="submit" class="btn btn-success"&gt;确认&lt;/button&gt;
                &lt;/div&gt;
            &lt;/form&gt;
        &lt;/div&gt;
    &lt;/div&gt;
&lt;/div&gt;

&lt;!-- 拒绝转账弹窗 --&gt;
&lt;div class="modal fade" id="rejectTransferModal" tabindex="-1"&gt;
    &lt;div class="modal-dialog"&gt;
        &lt;div class="modal-content"&gt;
            &lt;div class="modal-header"&gt;
                &lt;h5 class="modal-title"&gt;拒绝申请&lt;/h5&gt;
                &lt;button type="button" class="btn-close" data-bs-dismiss="modal"&gt;&lt;/button&gt;
            &lt;/div&gt;
            &lt;form method="post" id="rejectTransferForm"&gt;
                &lt;input type="hidden" name="action" value="reject_transfer"&gt;
                &lt;input type="hidden" name="transfer_id" id="reject_transfer_id" value=""&gt;
                &lt;input type="hidden" name="csrf_token" value="{$csrf_token}"&gt;
                &lt;div class="modal-body"&gt;
                    &lt;p class="mb-3"&gt;确定要拒绝此申请吗？&lt;/p&gt;
                    &lt;div class="mb-3"&gt;
                        &lt;label class="form-label"&gt;请输入二次密码确认&lt;/label&gt;
                        &lt;input type="password" class="form-control" name="second_password" id="reject_second_password" placeholder="请输入6位数字二次密码" maxlength="6" required&gt;
                    &lt;/div&gt;
                &lt;/div&gt;
                &lt;div class="modal-footer"&gt;
                    &lt;button type="button" class="btn btn-secondary" data-bs-dismiss="modal"&gt;取消&lt;/button&gt;
                    &lt;button type="submit" class="btn btn-danger"&gt;拒绝&lt;/button&gt;
                &lt;/div&gt;
            &lt;/form&gt;
        &lt;/div&gt;
    &lt;/div&gt;
&lt;/div&gt;

&lt;!-- 修改投资人弹窗 --&gt;';

$content = str_replace($search, $replace, $content);

// 在JavaScript部分添加新的函数
$jsSearch = 'function showCancelModal(transferId, type) {';
$jsReplace = 'function showConfirmTransferModal(transferId) {
    document.getElementById("confirm_transfer_id").value = transferId;
    document.getElementById("confirm_second_password").value = "";
    var modal = new bootstrap.Modal(document.getElementById("confirmTransferModal"));
    modal.show();
}

function showRejectTransferModal(transferId) {
    document.getElementById("reject_transfer_id").value = transferId;
    document.getElementById("reject_second_password").value = "";
    var modal = new bootstrap.Modal(document.getElementById("rejectTransferModal"));
    modal.show();
}

function showCancelModal(transferId, type) {';

$content = str_replace($jsSearch, $jsReplace, $content);

// 写回文件
file_put_contents($file, $content);
echo "Modals and JavaScript functions added successfully!\n";
